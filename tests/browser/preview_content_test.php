<?php
// Verify preview iframe pages have no trailing bottom margin that creates an unnecessary scrollbar.
define('SRC_ROOT', dirname(__DIR__, 2) . '/src');
if (!trim((string)shell_exec('command -v chromium'))) {
    echo "skip - Chromium not installed\n";
    exit(77);
}

class PreviewContentNFW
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

    public function registerFunction($name)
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
class_alias('PreviewContentNFW', 'NFW');
class_alias('PreviewContentNFW', 'NFWX');

$previewWorkBlock = '';
function display_work_media($work, $options)
{
    global $previewWorkBlock;
    return $previewWorkBlock;
}

$workBlock = <<<'HTML'
<div class="work-container">
    <section id="title"><h2>Work by author</h2></section>
    <div style="height: calc(100vh - 180px); background: #eee">content</div>
    <div class="links"><div class="item"><a href="#">download ZIP</a></div></div>
    <div class="mb-3 d-flex gap-2"></div>
</div>
HTML;

$votingButtons = '';
for ($i = 1; $i <= 10; $i++) {
    $votingButtons .= '<button type="button" class="btn btn-outline-success btn-vote" data-role="vote" data-work-id="1" data-vote-value="' . $i . '">' . $i . '</button>';
}
$votingBlock = '<div class="work-container"><div class="mb-3 d-flex gap-2">'
    . '<div class="btn-group btn-group-sm gap-2 w-640" role="group" aria-label="Voting options">' . $votingButtons . '</div>'
    . '</div></div>';

$basePath = 'file://' . dirname(SRC_ROOT) . '/public_html/';
$renderCompetition = function ($block) {
    $competition = ['id' => 11, 'title' => 'ZX Spectrum Graphics', 'event_id' => 73];
    $worksBlock = $block;
    ob_start();
    include SRC_ROOT . '/templates/works/admin/competition_preview.tpl';
    return ob_get_clean();
};
$cases = [
    'global adjacent works' => function () use ($basePath) {
        return '<!DOCTYPE html><html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1.0">'
            . '<link href="' . $basePath . 'vendor/bootstrap5/theme/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">'
            . '</head><body>'
            . '<div class="work-container"><p>first work</p></div>'
            . '<div class="work-container"><p>second work</p></div>'
            . '</body></html>';
    },
    'single work' => function () use ($workBlock) {
        global $previewWorkBlock;
        $previewWorkBlock = $workBlock;
        $record = [];
        ob_start();
        include SRC_ROOT . '/templates/works/admin/preview.tpl';
        return ob_get_clean();
    },
    'competition works' => function () use ($renderCompetition, $workBlock) {
        return $renderCompetition($workBlock);
    },
    'competition voting buttons 451' => function () use ($renderCompetition, $votingBlock) {
        return str_replace('</head>', "<style>body{width:451px}</style>\n</head>", $renderCompetition($votingBlock));
    },
    'competition voting buttons 320' => function () use ($renderCompetition, $votingBlock) {
        return str_replace('</head>', "<style>body{width:320px}</style>\n</head>", $renderCompetition($votingBlock));
    },
];

$mainCss = 'file://' . dirname(SRC_ROOT) . '/src/resources/main/main.css';
$script = <<<'HTML'
<script>
const check = (value, message) => { if (!value) throw Error(message); };
(async () => {
    try {
        const works = document.querySelectorAll('.work-container');
        check(works.length > 0, 'work container rendered');
        const firstStyle = getComputedStyle(works[0]);
        check(parseFloat(firstStyle.marginBottom) === 0, 'work container has no bottom margin: ' + firstStyle.marginBottom);
        if (works.length > 1) {
            const secondStyle = getComputedStyle(works[1]);
            check(parseFloat(secondStyle.marginTop) === 96, 'space between adjacent works preserved: ' + secondStyle.marginTop);
            check(parseFloat(secondStyle.marginBottom) === 0, 'last work container has no bottom margin: ' + secondStyle.marginBottom);
        }
        check(document.documentElement.scrollHeight <= document.documentElement.clientHeight,
            'preview page does not overflow viewport: ' + JSON.stringify({scrollHeight: document.documentElement.scrollHeight, clientHeight: document.documentElement.clientHeight}));
        const voteButtons = document.querySelectorAll('.work-container [data-role="vote"]');
        if (voteButtons.length > 0) {
            const lastVote = voteButtons[voteButtons.length - 1].getBoundingClientRect();
            const bodyRect = document.body.getBoundingClientRect();
            check(lastVote.left >= bodyRect.left - 0.5, 'vote buttons start inside preview: ' + lastVote.left);
            check(lastVote.right <= bodyRect.right + 0.5, 'vote buttons fit inside preview: ' + lastVote.right + ' > ' + bodyRect.right);
            check(lastVote.right < bodyRect.right - 4, 'vote buttons have right gutter: ' + lastVote.right + ' vs ' + bodyRect.right);
            check(document.documentElement.scrollWidth <= document.documentElement.clientWidth,
                'preview page does not overflow horizontally: ' + JSON.stringify({scrollWidth: document.documentElement.scrollWidth, clientWidth: document.documentElement.clientWidth}));
        }
        document.body.dataset.result = 'passed';
    } catch (error) {
        document.body.dataset.result = error.message;
    }
})();
</script>
HTML;

$failed = false;
foreach ($cases as $name => $render) {
    $html = $render();
    $html = str_replace(' crossorigin="anonymous"', '', $html);
    $html = str_replace('</head>', '<link rel="stylesheet" href="' . $mainCss . '">' . "\n</head>", $html);
    $html = str_replace('</body>', $script . "\n</body>", $html);
    $page = tempnam(sys_get_temp_dir(), 'preview-content-') . '.html';
    file_put_contents($page, $html);
    foreach ([390, 1365] as $width) {
        $dom = shell_exec('chromium --headless --disable-background-networking --disable-gpu --virtual-time-budget=3000 --window-size=' . $width . ',844 --dump-dom ' . escapeshellarg('file://' . $page));
        preg_match('/<body[^>]*data-result="([^"]*)"/', (string)$dom, $match);
        $result = html_entity_decode($match[1] ?? '', ENT_QUOTES);
        $ok = $result === 'passed';
        echo ($ok ? 'ok' : 'not ok') . ' - preview content ' . $name . ' ' . $width . ': ' . ($result ?: 'script did not finish') . "\n";
        $failed = $failed || !$ok;
    }
    unlink($page);
    unlink(substr($page, 0, -5));
}
exit($failed ? 1 : 0);
