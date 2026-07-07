<?php

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

final class Auto_Blogger_Permalink
{
    public static function structure_for_api(): string
    {
        return (string) get_option('permalink_structure', '');
    }
}
