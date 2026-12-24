<?php

namespace Tests\Unit;

use App\Rules\AudioFileRequired;
use App\Rules\ImageFileRequired;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class MediaUploadSizeTest extends TestCase
{
    public function test_word_audio_limit_and_error_message(): void
    {
        foreach ([50000 => true, 50001 => false] as $bytes => $expected) {
            $file = UploadedFile::fake()->create('word.mp3', 0, 'audio/mpeg');
            $file->sizeToReport = $bytes;
            $words = [['value' => 'example', 'audioFile' => $file]];
            $validator = Validator::make(['words' => $words], [
                'words.*' => [new AudioFileRequired(new Request(), $words)],
            ]);
            $this->assertSame($expected, $validator->passes());
            if (!$expected) {
                $this->assertStringContainsString('50 KB', $validator->errors()->first('words.0.audioFile'));
            }
        }
    }

    public function test_word_image_limit_and_error_message(): void
    {
        foreach ([300000 => true, 300001 => false] as $bytes => $expected) {
            $file = UploadedFile::fake()->image('word.png', 512, 512);
            $file->sizeToReport = $bytes;
            $words = [['value' => 'example', 'imageFile' => $file]];
            $validator = Validator::make(['words' => $words], [
                'words.*' => [new ImageFileRequired(new Request(), $words)],
            ]);
            $this->assertSame($expected, $validator->passes());
            if (!$expected) {
                $this->assertStringContainsString('300 KB', $validator->errors()->first('words.0.imageFile'));
            }
        }
    }
}
