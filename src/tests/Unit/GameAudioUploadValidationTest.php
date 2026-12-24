<?php

namespace Tests\Unit;

use App\Http\Controllers\GamesController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class GameAudioUploadValidationTest extends TestCase
{
    public function test_instruction_audio_limit_matches_alphatiles_in_bytes(): void
    {
        $controller = app(GamesController::class);
        $method = new \ReflectionMethod($controller, 'makeUpdateValidator');

        foreach ([300000 => true, 300001 => false] as $bytes => $shouldPass) {
            $file = UploadedFile::fake()->create('instructions.mp3', 0, 'audio/mpeg');
            $file->sizeToReport = $bytes;
            $request = Request::create('/', 'PATCH', [
                'items' => [['languagepackid' => 1]],
            ], [], ['items' => [['file' => $file]]]);
            $validator = $method->invoke($controller, $request);

            $this->assertSame($shouldPass, $validator->passes(), "Size: {$bytes} bytes");
            if (!$shouldPass) {
                $this->assertStringContainsString('300 KB', $validator->errors()->first('items.0.file'));
            }
        }
    }
}
