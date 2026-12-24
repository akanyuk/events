<?php
// Global fixtures for SsoPageTest; included only inside its isolated process.

class NFW
{
    public $lang = ['Authorization' => 'Authorization', 'Login' => 'Login', 'Password' => 'Password', 'GoIn' => 'Sign in'];
    public $base_path = '/';

    public static function i()
    {
        static $instance;
        return $instance ?? ($instance = new self());
    }

    public function getLang($name)
    {
        if ($name === 'users') {
            return ['Restore password' => 'Restore password', 'Registration' => 'Registration'];
        }
        return [];
    }

    public function assets($path)
    {
        return '/assets/' . $path;
    }
}
