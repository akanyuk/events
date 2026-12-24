<?php
// Global fixtures for VideoPlayerTest; included only inside its isolated process.

class NFW
{
    public $user = ['id' => 1];
    public $current_language = 'Russian';

    public static function i()
    {
        static $instance;
        return $instance ?? ($instance = new self());
    }

    public function registerFunction($name)
    {
    }

    public function getLang($name)
    {
        require SRC_ROOT . '/lang/' . $this->current_language . '/' . $name . '.php';
        return ${'lang_' . $name};
    }
}

class events
{
    public static function getManaged()
    {
        return [];
    }
}

class works_video
{
    public static function forWork(int $workId): array
    {
        if ($workId === 44) {
            return [['id' => 80, 'title' => '']];
        }
        if ($workId === 45) {
            return [['id' => 81, 'title' => 'Solo']];
        }
        if ($workId !== 42) {
            return [];
        }
        return [
            ['id' => 31, 'title' => '', 'filename' => 'private-a.mp4', 'filesize' => 123],
            ['id' => 12, 'title' => '<b>"Title" & demo</b>', 'filename' => 'private-b.mp4', 'filesize' => 456],
            ['id' => 16, 'title' => '  ', 'filename' => 'private-c.mp4', 'filesize' => 987],
        ];
    }
}

function cache_media($file, $width)
{
    return $file['url'];
}

require_once SRC_ROOT . '/functions/display_work_media.php';
