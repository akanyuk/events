<?php
/**
 * @var works $Module
 * @var array $event
 * @var array $records
 * @var int $defaultCompetition
 */
$lang_admin_works = NFW::i()->getLang('admin_works');
NFW::i()->assign('page_title', $event['title'] . ' / works');
NFW::i()->registerResource('jquery.activeForm');
NFW::i()->registerResource('jquery.ui.interactions');
NFW::i()->registerResource('bootstrap3.typeahead');
NFW::i()->registerResource('works-admin/list.css');
NFW::i()->registerResource('works-admin/sort.css');
NFW::i()->registerResource('works-admin/releases.js');
NFW::i()->registerResource('works-admin/sort.js');
NFW::i()->registerResource('works-admin/list.js');
NFW::i()->breadcrumb = [
    ['url' => 'admin/events?action=update&record_id=' . $event['id'], 'desc' => $event['title']],
    ['desc' => $lang_admin_works['works']],
];
$config = [
    'lang' => $lang_admin_works,
    'noteUrl' => $Module->formatURL('my_status') . '&record_id=',
    'readUrl' => $Module->formatURL('mark_read'),
    'sortUrl' => $Module->formatURL('set_pos'),
    'releaseUrl' => NFW::i()->base_path . 'admin/works_media?action=make_release&record_id=',
];
require __DIR__ . '/_list.tpl';
require __DIR__ . '/_insert.tpl';
?>
<script>
(function () {
    const root = document.getElementById('event-works');
    initWorksList(root, <?php echo json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) ?>);

    const insertDialog = $('#works-insert-dialog');
    $('#works-insert').on('click', function () {
        const selected = root.querySelector('#filter-compo').value;
        const field = insertDialog.find('select[name="competition_id"]');
        if (selected !== '0' && field.find('option[value="' + selected + '"]').length) field.val(selected);
        insertDialog.find('form').resetForm().trigger('cleanErrors');
        insertDialog.modal('show');
    });
    insertDialog.find('form').activeForm({
        success: function (response) {
            insertDialog.modal('hide');
            window.location.href = '<?php echo $Module->formatURL('update') ?>&record_id=' + response.record_id;
            return false;
        }
    });
    const platforms = <?php echo json_encode($Module->attributes['platform']['options'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    $('input[name="platform"]').typeahead({source: platforms, minLength: 0}).attr('autocomplete', 'off');
    $('#works-insert-submit').on('click', function () {
        insertDialog.find('form').submit();
    });
})();
</script>
