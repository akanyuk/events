<?php
// Render the real competition preview template with fixture data and exercise voting UI.
define('SRC_ROOT', dirname(__DIR__, 2) . '/src');
if (!trim((string)shell_exec('command -v chromium'))) {
    echo "skip - Chromium not installed\n";
    exit(77);
}

class CompetitionPreviewNFW
{
    public $base_path;
    public $lang = ['lang' => 'en'];
    public $cfg = ['cookie' => ['domain' => 'localhost']];
    public $user = ['is_guest' => false];
    public $mainBottomScript = '';

    public function __construct()
    {
        $this->base_path = 'file://' . dirname(SRC_ROOT) . '/public_html/';
    }

    public static function i()
    {
        static $instance;
        return $instance ?? ($instance = new self());
    }

    public function registerResource($name)
    {
    }

    public function findTemplatePath($name)
    {
        return SRC_ROOT . '/templates/' . $name;
    }

    public function fetch($file, $vars = [])
    {
        extract($vars);
        ob_start();
        include $file;
        return ob_get_clean();
    }
}

class_alias('CompetitionPreviewNFW', 'NFW');
class_alias('CompetitionPreviewNFW', 'NFWX');

$competition = ['id' => 11, 'title' => 'ZX Spectrum Graphics', 'event_id' => 73];
$worksBlock = <<<'HTML'
<div class="work-container" data-work="1">
    <section id="title"><h2>1. <a href="/admin/works?action=update&amp;record_id=7" target="_blank" rel="noopener">First Work</a></h2></section>
    <div class="vote-options">
        <button type="button" class="btn btn-vote" data-role="vote" data-work-id="7" data-vote-value="2">2</button>
        <button type="button" class="btn btn-vote" data-role="vote" data-work-id="7" data-vote-value="3">3</button>
        <button type="button" class="btn btn-vote" data-role="vote" data-work-id="7" data-vote-value="5">5</button>
    </div>
</div>
<div class="work-container" data-work="2">
    <section id="title"><h2>2. <a href="/admin/works?action=update&amp;record_id=8" target="_blank" rel="noopener">Second Work</a></h2></section>
    <div class="vote-options">
        <button type="button" class="btn btn-vote" data-role="vote" data-work-id="8" data-vote-value="2">2</button>
        <button type="button" class="btn btn-vote" data-role="vote" data-work-id="8" data-vote-value="4">4</button>
    </div>
</div>
HTML;
$template = SRC_ROOT . '/templates/works/admin/competition_preview.tpl';
if (!is_file($template)) {
    echo "not ok - competition preview template missing\n";
    exit(1);
}
ob_start();
include $template;
$html = ob_get_clean();
$script = <<<'HTML'
<script>
const check = (value, message) => { if (!value) throw Error(message); };
const until = async (test, message) => { const end = Date.now() + 2000; while (Date.now() < end) { if (test()) return; await new Promise(r => setTimeout(r, 20)); } check(false, message); };
(async () => {
    try {
        check(document.body.textContent.includes('ZX Spectrum Graphics'), 'competition title shown');
        check(document.body.textContent.includes('Preview'), 'preview badge shown');
        check(document.querySelector('[data-bs-title="Votes are not saved"]'), 'preview badge tooltip');
        check(!document.querySelector('#votekey, #voting-username, #offcanvasRequestVotekey'), 'no real voting form');
        const votes1 = [...document.querySelectorAll('button[data-work-id="7"]')];
        const votes2 = [...document.querySelectorAll('button[data-work-id="8"]')];
        check(votes1.length === 3 && votes2.length === 2, 'vote options rendered');
        let fetchCalls = 0;
        window.fetch = () => { fetchCalls++; throw Error('fetch must not run in preview'); };
        votes1[1].click();
        check(votes1[1].classList.contains('active') && votes1.filter(b => b.classList.contains('active')).length === 1, 'set preview vote');
        votes1[2].click();
        check(!votes1[1].classList.contains('active') && votes1[2].classList.contains('active'), 'change preview vote');
        votes1[2].click();
        check(votes1.every(b => !b.classList.contains('active')), 'clear preview vote');
        votes2[1].click();
        check(votes2[1].classList.contains('active') && votes1.every(b => !b.classList.contains('active')), 'votes are independent per work');
        check(fetchCalls === 0, 'preview vote does not send requests');
        document.body.dataset.result = 'passed';
    } catch (error) {
        document.body.dataset.result = error.message;
    }
})();
</script>
HTML;
$html = str_replace('</body>', $script . "\n</body>", $html);
$page = tempnam(sys_get_temp_dir(), 'competition-preview-') . '.html';
file_put_contents($page, $html);
$dom = shell_exec('chromium --headless --disable-background-networking --disable-gpu --virtual-time-budget=3000 --window-size=900,844 --dump-dom ' . escapeshellarg('file://' . $page));
preg_match('/<body[^>]*data-result="([^"]*)"/', (string)$dom, $match);
$ok = ($match[1] ?? '') === 'passed';
echo ($ok ? 'ok' : 'not ok') . ' - competition preview: ' . ($match[1] ?? 'script did not finish') . "\n";
unlink($page);
unlink(substr($page, 0, -5));
exit($ok ? 0 : 1);
