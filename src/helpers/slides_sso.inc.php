<?php
require_once __DIR__ . '/chat_sso.inc.php';

function slides_callback($client): string {
    $urls = [
        'local' => 'http://demodulation.local/eventslides2/?action=Login',
        'prod' => 'https://demodulation.retroscene.org/eventslides2/?action=Login',
    ];
    return is_string($client) ? ($urls[$client] ?? '') : '';
}

function slides_media(array $work, int $eventID, int $workID, string $url): ?array {
    if ((int) ($work['event_id'] ?? 0) !== $eventID || (int) ($work['id'] ?? 0) !== $workID || $url === '') {
        return null;
    }
    // Never open the supplied URL. Only serve files selected for the slideshow.
    foreach ([$work['screenshot'], $work['image_files'][0] ?? null, $work['audio_files'][0] ?? null] as $file) {
        if ($file && $file['url'] === $url) {
            return $file;
        }
    }
    return null;
}

/** An unspent S256 challenge marks a code; an empty challenge marks a grant. */
class SlidesGrants {
    private $db;

    public function __construct($db) {
        $this->db = $db;
    }

    private function query(string $sql) {
        $result = $this->db->query($sql);
        if (!$result) {
            throw new RuntimeException('Slides storage unavailable');
        }
        return $result;
    }

    public function allowed(int $uid, int $event, int $unverifiedGroup): bool {
        // Same user/group roles and event managers as events::getManaged().
        // Its empty result cannot distinguish a DB failure from a revoked role.
        $result = $this->query("SELECT u.is_blocked, u.is_group, u.group_id
            FROM users u JOIN events e ON e.id=$event
            WHERE u.id=$uid AND (
                EXISTS (SELECT 1 FROM events_managers m WHERE m.user_id=u.id AND m.event_id=e.id)
                OR EXISTS (SELECT 1 FROM users_role r JOIN permissions p ON p.role=r.role
                    WHERE r.user_id IN (u.id,u.group_id) AND p.module='events' AND p.action='manage')
            )");
        $user = $this->db->fetch_assoc($result);
        return $user && chat_sso_user_allowed($user, $unverifiedGroup);
    }

    public function issue(int $uid, int $event, string $client, string $challenge, int $now): string {
        if (!slides_callback($client) || !preg_match('/\A[A-Za-z0-9_-]{43}\z/', $challenge)) {
            throw new InvalidArgumentException('Invalid slides request');
        }
        $code = bin2hex(random_bytes(32));
        $digest = hash('sha256', $code);
        $this->query("DELETE FROM slides_grants WHERE expires_at <= $now");
        $this->query("INSERT INTO slides_grants (digest,user_id,event_id,client,challenge,expires_at)
            VALUES ('$digest',$uid,$event,'$client','$challenge'," . ($now + 60) . ')');
        return $code;
    }

    public function exchange(string $code, int $event, string $client, string $verifier, int $now): ?array {
        if (!slides_callback($client) || !preg_match('/\A[A-Za-z0-9._~-]{43,128}\z/', $verifier)) {
            return null;
        }
        $challenge = chat_sso_base64url(hash('sha256', $verifier, true));
        $old = hash('sha256', $code);
        $token = bin2hex(random_bytes(32));
        $digest = hash('sha256', $token);
        $expires = $now + 14 * 86400;
        // A single conditional update also consumes the code atomically on MyISAM.
        $this->query("UPDATE slides_grants SET digest='$digest', challenge='', expires_at=$expires
            WHERE digest='$old' AND event_id=$event AND client='$client' AND challenge='$challenge' AND expires_at>$now");
        return $this->db->affected_rows() === 1 ? ['token' => $token, 'expires_at' => $expires] : null;
    }

    public function find(string $token, int $event, int $now): int {
        $digest = hash('sha256', $token);
        $result = $this->query("SELECT user_id FROM slides_grants WHERE digest='$digest'
            AND challenge='' AND event_id=$event AND expires_at>$now");
        return (int) ($this->db->fetch_assoc($result)['user_id'] ?? 0);
    }

    public function revoke(string $token): void {
        $digest = hash('sha256', $token);
        $this->query("DELETE FROM slides_grants WHERE digest='$digest' AND challenge='' ");
    }
}
