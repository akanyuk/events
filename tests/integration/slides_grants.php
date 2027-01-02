<?php
// Run directly with PHP + pdo_sqlite; exercise the real compare-and-swap SQL.
function check($ok, $case) {
    if (!$ok) throw new RuntimeException($case);
}
class SlidesAdapter {
    private $db;
    private $affected;
    public function __construct() {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
    }
    public function query($sql) {
        $stmt = $this->db->query($sql);
        $this->affected = $stmt ? $stmt->rowCount() : 0;
        return $stmt;
    }
    public function affected_rows() { return $this->affected; }
    public function fetch_assoc($result) { return $result->fetch(PDO::FETCH_ASSOC); }
}
$root = dirname(__DIR__, 2);
check(is_file($root.'/src/helpers/slides_sso.inc.php'), 'Missing slides grant exchange');
require $root.'/src/helpers/slides_sso.inc.php';
$db = new SlidesAdapter();
$db->query('CREATE TABLE slides_grants (digest CHAR(64) PRIMARY KEY, user_id INT, event_id INT, client CHAR(8), challenge CHAR(43), expires_at INT)');
$store = new SlidesGrants($db);
$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
$challenge = 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM';
foreach (['local', 'prod'] as $client) {
    $code = $store->issue(19, 3, $client, $challenge, 1000);
    check(!$store->find($code, 3, 1001), 'code is not access');
    check(!$store->exchange($code, 3, $client, str_repeat('x', 43), 1001), 'wrong verifier');
    check(!$store->exchange($code, 3, $client === 'local' ? 'prod' : 'local', $verifier, 1001), 'wrong client');
    check(!$store->exchange($code, 4, $client, $verifier, 1001), 'wrong event');
    $grant = $store->exchange($code, 3, $client, $verifier, 1001);
    check($grant && $grant['expires_at'] === 1210601, '14 days');
    check(!$store->exchange($code, 3, $client, $verifier, 1001), 'no replay');
    check(!$store->find($grant['token'], 4, 1010), 'event scope');
    check(!$store->find($grant['token'], 3, 1210601), 'expired');
    check($store->find($grant['token'], 3, 1210600) === 19, 'operator');
    $store->revoke($grant['token']);
    check(!$store->find($grant['token'], 3, 1010), 'revoked');
    $code = $store->issue(19, 3, $client, $challenge, 1000);
    check(!$store->exchange($code, 3, $client, $verifier, 1060), 'code expired');
}
check(!slides_callback('other'), 'unknown origin');
$db->query('CREATE TABLE users (id INT, group_id INT, is_blocked INT, is_group INT)');
$db->query('CREATE TABLE events (id INT)');
$db->query('CREATE TABLE events_managers (user_id INT, event_id INT)');
$db->query('CREATE TABLE users_role (user_id INT, role TEXT)');
$db->query('CREATE TABLE permissions (role TEXT, module TEXT, action TEXT)');
$db->query('INSERT INTO users VALUES (19,3,0,0)');
$db->query('INSERT INTO events VALUES (3),(4)');
$db->query('INSERT INTO events_managers VALUES (19,3)');
check($store->allowed(19, 3, 4), 'manager of the event');
check(!$store->allowed(19, 4, 4), 'not a manager of another event');
$db->query("INSERT INTO users_role VALUES (3,'admin')");
$db->query("INSERT INTO permissions VALUES ('admin','events','manage')");
check($store->allowed(19, 4, 4), 'group permission');
$db->query('DELETE FROM permissions');
check(!$store->allowed(19, 4, 4), 'permission revoked');
$db->query('UPDATE users SET is_blocked=1');
check(!$store->allowed(19, 3, 4), 'manager blocked');
$db->query('DROP TABLE events_managers');
$unavailable = false;
try {
    $store->allowed(19, 3, 4);
} catch (RuntimeException $e) {
    $unavailable = true;
}
check($unavailable, 'storage failure must not look like revoked access');
echo "OK slides grants\n";
