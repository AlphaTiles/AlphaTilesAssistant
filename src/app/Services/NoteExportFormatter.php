<?php

namespace App\Services;

class NoteExportFormatter
{
    public static function format(string $text): string
    {
        return str_replace(["\r\n", "\r", "\n", "\t"], ' ', $text);
    }
}
