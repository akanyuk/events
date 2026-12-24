<?php

require_once SRC_ROOT . '/helpers/release_archive.inc.php';
require_once SRC_ROOT . '/helpers/works_media_archive.inc.php';

/**
 * @desc Manage works media
 */
class works_media extends media {
    function __construct($options = false) {
        $this->db_table = 'media';

        if (!is_array($options)) {
            parent::__construct($options);
            return;
        }

        parent::__construct();
    }

    private function jsonResponseRecord(array $mediaInfo): array {
        return [
            'result' => 'success',
            'id' => $this->record['id'],
            'type' => $this->record['type'],
            'filesize_str' => $this->record['filesize_str'],
            'posted' => $this->record['posted'],
            'posted_username' => $this->record['posted_username'],
            'url' => $this->record['url'],
            'basename' => $this->record['basename'],
            'extension' => $this->record['extension'],
            'tmb_prefix' => $this->record['tmb_prefix'] ?? null,
            'icons' => $this->record['icons'],
            'mediaInfo' => $mediaInfo,
        ];
    }

    private function updateMediaProperties(int $workID, array $mediaInfo): bool {
        $query = array('UPDATE' => 'works', 'SET' => 'media_info=\'' . NFW::i()->serializeArray($mediaInfo) . '\'', 'WHERE' => 'id=' . $workID);
        if (!NFW::i()->db->query_build($query)) {
            $this->error('Unable to update media_info', __FILE__, __LINE__, NFW::i()->db->error());
            return false;
        }

        return true;
    }

    private function deleteReleaseFile($works_record): bool {
        if (!$works_record['release_basename']) {
            return true;
        }

        $filename = PUBLIC_HTML . '/files/' . $works_record['event_alias'] . '/' . $works_record['competition_alias'] . '/' . $works_record['release_basename'];

        if (!file_exists($filename)) {
            return true;
        }

        if (!unlink($filename)) {
            $this->error('Unable to delete release file.');
            return false;
        }

        return true;
    }

    function generateDescription($works_record): string {
        $description = 'Full name of prod: ' . $works_record['title'] . "\n";
        $description .= $works_record['author'] ? 'Author: ' . $works_record['author'] . "\n" : '';
        $description .= 'Event: ' . $works_record['event_title'] . ' (' . (date('d.m.Y', $works_record['event_from']) == date('d.m.Y', $works_record['event_to']) ? date('d.m.Y', $works_record['event_from']) : date('d.m.Y', $works_record['event_from']) . ' - ' . date('d.m.Y', $works_record['event_to'])) . ')' . "\n";
        $description .= 'Compo: ' . $works_record['competition_title'] . "\n";
        $description .= 'Platform: ' . $works_record['platform'] . ($works_record['format'] ? ' / ' . $works_record['format'] : '');
        $description .= "\n\n" . 'Link: ' . $works_record['main_link'];

        return $description;
    }

    function actionAdminUpdateProperties() {
        $this->error_report_type = 'plain';

        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $req = json_decode(file_get_contents('php://input'));
        if (!$this->load($req->id)) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $props = $CWorks->record['media_props'];
        $props[$req->id][$req->prop] = $req->value;

        if (!$this->updateMediaProperties($CWorks->record['id'], $props)) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminUpdateFileProps($CWorks->record['id'], $this->record['basename'], $props[$req->id]);
        NFWX::i()->jsonSuccess();
    }

    function actionAdminRenameFile() {
        if (!$this->load($_POST['file_id'])) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        if ($this->record['basename'] == $_POST['basename']) {
            NFWX::i()->jsonSuccess([
                'id' => $this->record['id'],
                'basename' => $this->record['basename'],
            ]);
        }

        $oldName = $this->record['basename'];
        $this->record['basename'] = $_POST['basename'] ?? '';
        $errors = $this->validate();
        if (!empty($errors)) {
            NFWX::i()->jsonError(400, $errors);
        }

        $this->save();
        if ($this->error) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminRenameFile($this->record['owner_id'], $oldName, $this->record['basename']);

        NFWX::i()->jsonSuccess([
            'id' => $this->record['id'],
            'basename' => $this->record['basename'],
        ]);
    }

    function actionAdminPreviewZx() {
        if (!$this->load($_POST['file_id'], array('load_data' => true))) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $CWorks = new works($_POST['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $ZXGFX = new ZXGFX();
        $ZXGFX->setPalette(NFW::i()->cfg['zxgfx']['palette']);
        $ZXGFX->setOutputType('gif');
        $ZXGFX->setBorder('none');
        $ZXGFX->setOption('showHiddenPixels', true);
        $ZXGFX->setOption('isTransparent');
        if (!$ZXGFX->loadData($this->record['data'])) {
            $this->error('Unable to load selected file for conversion.', __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        NFWX::i()->jsonSuccess(['data' => base64_encode($ZXGFX->generate())]);
    }

    function actionAdminConvertZx() {
        if (!$this->load($_POST['file_id'], array('load_data' => true))) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $CWorks = new works($_POST['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $origBasename = $this->record['basename'];

        $data = $this->record['data'];
        $mediaProps = $CWorks->record['media_props'];

        $ZXGFX = new ZXGFX();
        $ZXGFX->setOutputScale(3);
        $ZXGFX->setOutputType('png');
        $ZXGFX->setPalette(NFW::i()->cfg['zxgfx']['palette']);
        $ZXGFX->setBorder(NFW::i()->cfg['zxgfx']['border']);
        $ZXGFX->setBorderColor($_POST['border_color']);
        if (!$ZXGFX->loadData($data)) {
            $this->error('Unable to load selected file for conversion.', __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }
        $basename1 = $this->record['filename'] . '.' . $ZXGFX->getOutputType();
        $this->insertFromString($ZXGFX->generate(), array(
            'owner_class' => 'works',
            'owner_id' => $CWorks->record['id'],
            'secure_storage' => true,
            'basename' => $basename1,
        ));

        $props1 = [
            'screenshot' => 1,
            'image' => 0,
            'audio' => 0,
            'voting' => 0,
            'release' => 0,
        ];
        $mediaProps[$this->record['id']] = $props1;

        $responseRecord = $this->jsonResponseRecord($mediaProps[$this->record['id']]);

        $ZXGFX = new ZXGFX();
        $ZXGFX->setOutputScale(NFW::i()->cfg['zxgfx']['output_scale']);
        $ZXGFX->setPalette(NFW::i()->cfg['zxgfx']['palette']);
        $ZXGFX->setOutputType('gif');
        $ZXGFX->setBorder(NFW::i()->cfg['zxgfx']['border']);
        $ZXGFX->setBorderColor($_POST['border_color']);
        if (!$ZXGFX->loadData($data)) {
            $this->error('Unable to load selected file for conversion.', __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }
        $basename2 = 'main.' . $ZXGFX->getOutputType();
        $this->insertFromString($ZXGFX->generate(), array(
            'owner_class' => 'works',
            'owner_id' => $CWorks->record['id'],
            'secure_storage' => true,
            'basename' => $basename2,
        ));

        $props2 = [
            'screenshot' => 0,
            'image' => 1,
            'audio' => 0,
            'voting' => 0,
            'release' => 0,
        ];
        $mediaProps[$this->record['id']] = $props2;

        if (!$this->updateMediaProperties($CWorks->record['id'], $mediaProps)) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminConvertZX($this->record['owner_id'], $basename1, $basename2, $origBasename);
        works_activity::adminUpdateFileProps($this->record['owner_id'], $basename1, $props1);
        works_activity::adminUpdateFileProps($this->record['owner_id'], $basename2, $props2);

        NFWX::i()->jsonSuccess([$responseRecord, $this->jsonResponseRecord($mediaProps[$this->record['id']])]);
    }

    function actionAdminFileIdDiz() {
        $this->error_report_type = 'active_form';

        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $this->insertFromString($this->generateDescription($CWorks->record), array('owner_class' => 'works', 'owner_id' => $CWorks->record['id'], 'secure_storage' => true, 'basename' => 'file_id.diz'));

        $props = [
            'screenshot' => 0,
            'image' => 0,
            'audio' => 0,
            'voting' => 0,
            'release' => 1,
        ];
        $mediaProps = $CWorks->record['media_props'];
        $mediaProps[$this->record['id']] = $props;
        if (!$this->updateMediaProperties($CWorks->record['id'], $mediaProps)) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminFileIdDiz($CWorks->record['id']);
        works_activity::adminUpdateFileProps($this->record['owner_id'], 'file_id.diz', $props);

        NFWX::i()->jsonSuccess($this->jsonResponseRecord($mediaProps[$this->record['id']]));
    }

    private function releaseSkip(array $work, bool $bulk): ?array {
        if (!empty($work['is_release_disabled'])) {
            return ['result' => 'skipped', 'reason' => 'disabled'];
        }
        if (!empty($work['release_link'])) {
            return ['result' => 'skipped', 'reason' => 'exists', 'url' => rawurlencode($work['release_link']['url'])];
        }
        if ($bulk && empty($work['status_info']['release'])) {
            return ['result' => 'skipped', 'reason' => 'ineligible'];
        }
        if (empty($work['release_files'])) {
            return ['result' => 'skipped', 'reason' => 'no_files'];
        }
        return null;
    }

    function actionAdminMakeRelease() {
        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $work = $CWorks->record;
        $mode = $_POST['missing_only'] ?? null;
        if ($mode !== null && ($skip = $this->releaseSkip($work, $mode !== 'single'))) {
            return NFWX::i()->jsonSuccess($skip);
        }
        if (empty($work['release_files'])) {
            $this->error('Nothing to add into archive!' . "\n" . 'Please check almost one "Release" button.', __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $relativeDir = '/files/' . $work['event_alias'] . '/' . $work['competition_alias'];
        $packDir = PUBLIC_HTML . $relativeDir;
        if (!is_dir($packDir) && !@mkdir($packDir, 0777, true) && !is_dir($packDir)) {
            NFWX::i()->jsonError(400, 'Unable to create release directory.');
        }

        $custom = $_POST['release_basename'] ?? '';
        $name = is_string($custom) ? NFWX::i()->safeFilename($custom) : '';
        $basename = ($name ?: NFWX::i()->safeFilename($work['title'])) . '.zip';
        $url = NFW::i()->absolute_path . $relativeDir . '/' . $basename;
        $previous = $work['release_basename'] ? $packDir . '/' . basename($work['release_basename']) : '';
        $beforePublish = null;
        if ($mode !== null) {
            // A stored name can outlive the file. Never replace or remove a file that reappears.
            $previous = '';
            $beforePublish = function () use ($work, $mode, &$skip) {
                clearstatcache();
                $current = (new works($work['id']))->record;
                if (empty($current['id'])) {
                    throw new RuntimeException('Unable to reload work.');
                }
                $skip = $this->releaseSkip($current, $mode !== 'single');
                if ($skip || $current['release_basename'] !== $work['release_basename']
                    || $current['release_files'] !== $work['release_files']
                    || $current['event_alias'] !== $work['event_alias']
                    || $current['competition_alias'] !== $work['competition_alias']) {
                    throw new RuntimeException('Release changed during generation. Refresh the page to check.');
                }
            };
        }
        $description = $this->generateDescription($work) . "\nDownload: " . $url;
        try {
            $warnings = release_build($work['release_files'], $packDir . '/' . $basename, $previous, $description,
                function () use ($work, $basename) {
                    $db = NFW::i()->db;
                    $result = $db->query_build([
                        'SELECT' => 'release_basename',
                        'FROM' => 'works',
                        'WHERE' => 'id=' . intval($work['id']),
                    ]);
                    $current = $result ? $db->fetch_assoc($result) : false;
                    if (!$current || $current['release_basename'] !== $work['release_basename']) {
                        throw new RuntimeException('Release changed during generation. Refresh the page to check.');
                    }
                    if ($current['release_basename'] === $basename) return true;
                    return $db->query_build([
                        'UPDATE' => 'works',
                        'SET' => "release_basename='" . $db->escape($basename) . "'",
                        'WHERE' => 'id=' . intval($work['id']),
                    ]);
                }, null, $beforePublish);
        } catch (RuntimeException $error) {
            if (isset($skip)) return NFWX::i()->jsonSuccess($skip);
            $this->error($error->getMessage(), __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminMakeRelease($work['id'], $basename);
        NFWX::i()->jsonSuccess(['result' => 'success', 'url' => rawurlencode($url), 'warnings' => $warnings]);
    }

    function actionAdminRemoveRelease() {
        $this->error_report_type = 'plain';

        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        if (!$this->deleteReleaseFile($CWorks->record)) {
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        works_activity::adminRemoveRelease($CWorks->record['id']);
        NFWX::i()->jsonSuccess();
    }

    function actionAdminDownloadFiles() {
        $CWorks = new works($_GET['record_id']);
        if (!$CWorks->record['id']) {
            $this->error($CWorks->last_msg, __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $dirName = works_media_archive_work_directory(
            $CWorks->record['competition_title'],
            $CWorks->record['title'],
            $CWorks->record['author']
        );
        $tmpName = tempnam(sys_get_temp_dir(), "_WORK_FILES_");

        $zip = new ZipArchive;
        $result = $zip->open($tmpName, ZipArchive::OVERWRITE);
        if ($result === false) {
            $this->error("open temporary zip file failed", __FILE__, __LINE__);
            NFWX::i()->jsonError(400, $this->last_msg);
        }

        $alreadyAdded = array();
        foreach ($CWorks->record['media_info'] as $a) {
            $basename = str_replace('/', '^', strtolower($a['basename']));
            $basename = in_array($basename, $alreadyAdded) ? $a['id'] . '/' . $basename : $basename;
            $alreadyAdded[] = $basename;
            $zip->addFile($a['fullpath'], $dirName . '/' . $basename);
        }

        $videoIndex = 0;
        foreach (works_video::archiveFiles((int) $CWorks->record['id']) as $video) {
            if (!is_file($video['path'])) {
                continue;
            }
            $entry = works_media_archive_video_entry(
                $CWorks->record['competition_title'],
                $CWorks->record['title'],
                $CWorks->record['author'],
                $videoIndex++,
                $video['extension'] ?? 'mp4'
            );
            $zip->addFile($video['path'], $entry);
        }

        $zip->close();

        header("Content-Description: File Transfer");
        header("Content-Type: application/zip");
        header("Content-Disposition: attachment; filename=\"" . NFWX::i()->safeFilename($CWorks->record['title']) . ".zip\"");
        readfile($tmpName);
        NFW::i()->stop();
    }
}
