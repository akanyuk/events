<?php
// Global fixtures for VoteResultsWarningTest; included only inside its isolated process.

class NFW
{
    public $absolute_path = 'http://events.local';

    public static function i()
    {
        static $instance;
        return $instance ?? ($instance = new self());
    }
}

class vote
{
    public function formatURL($action)
    {
        return '/admin/vote?action=' . $action;
    }
}
