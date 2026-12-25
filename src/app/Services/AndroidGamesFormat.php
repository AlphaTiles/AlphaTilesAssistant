<?php

namespace App\Services;

use RuntimeException;

class AndroidGamesFormat
{
    public function convert(string $content): string
    {
        $lines = preg_split('/\r\n|\n|\r/', rtrim($content, "\r\n"));
        $output = ["Door\tCountry\tChallengeLevel\tColor\tInstructionAudio\tAudioDuration\tSyllOrTile\tStagesIncluded\tLookBackWindow\tReqAccuracy\tMinAttempts\tDoorTextColor"];

        foreach (array_slice($lines, 1) as $line) {
            $fields = explode("\t", $line);
            if (count($fields) < 12 || !is_numeric($fields[9]) || !is_numeric($fields[10]) || !is_numeric($fields[11])) {
                throw new RuntimeException('Invalid games data in the language pack.');
            }
            $output[] = implode("\t", array_merge(array_slice($fields, 0, 8), [
                (string) (int) $fields[9],
                (string) (int) round((float) $fields[10] * 100),
                (string) (int) $fields[11],
                '',
            ]));
        }

        return implode("\n", $output)."\n";
    }
}
