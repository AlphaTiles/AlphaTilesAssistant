<?php

namespace App\Enums;

use App\Services\ValidationService;

enum ErrorTypeEnum: string
{
    case NO_KEYBOARD_KEYS            = 'no_keyboard_keys';
    case MISSING_WORD_AUDIO_FILE       = 'missing_word_audio_file';
    case MISSING_WORD_IMAGE_FILE       = 'missing_word_image_file';
    case MISSING_SYLLABLE_AUDIO_FILE       = 'missing_syllable_audio_file';
    case MISSING_TILE_AUDIO_FILE       = 'missing_tile_audio_file';
    case COLOR_KEY                    = 'color_key';
    case DUPLICATE_KEY                 = 'duplicate_key';
    case DUPLICATE_SYLLABLE            = 'duplicate_syllable';
    case DUPLICATE_TILE                = 'duplicate_tile';
    case DUPLICATE_WORD                = 'duplicate_word';
    case EMPTY_DISTRACTOR_SYLLABLE      = 'empty_distractor_syllable';
    case EMPTY_DISTRACTOR_TILE         = 'empty_distractor_tile';
    case EMPTY_TYPE_TILE              = 'empty_type_tile';
    case KEY_NOT_USED_IN_WORDS        = 'key_not_used_in_words';
    case TILE_USAGE                    = 'tile_usage';
    case PARSE_WORD_INTO_TILES         = 'parse_word_into_tiles';
    case PARSE_WORD_INTO_KEYS          = 'parse_word_into_keys';
    case MISSING_APP_ID                 = 'missing_app_id';
    case SHARE_TOO_FEW_ROWS            = 'share_too_few_rows';
    case LARGE_GAME_AUDIO = 'large_game_audio';
    case LARGE_WORD_AUDIO = 'large_word_audio';
    case LARGE_WORD_IMAGE = 'large_word_image';
    case LARGE_TILE_AUDIO = 'large_tile_audio';
    case LARGE_SYLLABLE_AUDIO = 'large_syllable_audio';
    case LARGE_RESOURCE_IMAGE = 'large_resource_image';

    public function label(): string
    {
        return match($this) {
            self::NO_KEYBOARD_KEYS => __('No keyboard keys found'),
            self::MISSING_WORD_AUDIO_FILE => __('An audio file is required'),
            self::MISSING_WORD_IMAGE_FILE => __('An image file is required'),
            self::MISSING_SYLLABLE_AUDIO_FILE => __('An audio file is required'),
            self::MISSING_TILE_AUDIO_FILE => __('An audio file is required'),
            self::COLOR_KEY                 => __('The following keys are not color coded'),
            self::DUPLICATE_KEY          => __('The following keys are duplicate'),
            self::DUPLICATE_SYLLABLE     => __('The following syllables are duplicate'),
            self::DUPLICATE_TILE          => __('The following tiles are duplicate'),
            self::DUPLICATE_WORD           => __('The following words are duplicate'),
            self::EMPTY_DISTRACTOR_SYLLABLE => __('Distractors cannot be empty'),
            self::EMPTY_DISTRACTOR_TILE         => __('Distractors cannot be empty'),
            self::EMPTY_TYPE_TILE         => __('Type cannot be empty'),
            self::KEY_NOT_USED_IN_WORDS   => __('The following keys are not used in any words'),
            self::TILE_USAGE               => __('It is recommended that each tile be used at least :count times', ['count' => ValidationService::NUM_TIMES_TILES_WANTED_IN_WORDS]),
            self::PARSE_WORD_INTO_TILES   => __('Words could not be parsed into tiles'),
            self::PARSE_WORD_INTO_KEYS    => __('Words could not be parsed into keys'),
            self::MISSING_APP_ID          => __('The App ID is missing from the game settings. Please upload a valid google-services.json file under "Game Settings" to extract the App ID.'),
            self::SHARE_TOO_FEW_ROWS => __('The share tab must have at least 2 rows. Add a Share link in Game Settings.'),
            self::LARGE_GAME_AUDIO => __('Instruction audio files must be no larger than 300 KB. Upload a smaller replacement.'),
            self::LARGE_WORD_AUDIO, self::LARGE_TILE_AUDIO, self::LARGE_SYLLABLE_AUDIO => __('Audio files must be no larger than 50 KB. Upload a smaller replacement.'),
            self::LARGE_WORD_IMAGE, self::LARGE_RESOURCE_IMAGE => __('Image files must be no larger than 300 KB. Upload a smaller replacement.'),
        };
    }

    public function tab(): TabEnum
    {
        return match($this) {
            self::NO_KEYBOARD_KEYS => TabEnum::KEY,
            self::MISSING_WORD_AUDIO_FILE => TabEnum::WORD,
            self::MISSING_WORD_IMAGE_FILE => TabEnum::WORD,
            self::MISSING_SYLLABLE_AUDIO_FILE => TabEnum::SYLLABLE,
            self::MISSING_TILE_AUDIO_FILE => TabEnum::TILE,
            self::COLOR_KEY => TabEnum::KEY,
            self::DUPLICATE_KEY => TabEnum::KEY,
            self::DUPLICATE_SYLLABLE => TabEnum::SYLLABLE,
            self::DUPLICATE_TILE => TabEnum::TILE,
            self::DUPLICATE_WORD => TabEnum::WORD,
            self::EMPTY_DISTRACTOR_SYLLABLE => TabEnum::SYLLABLE,
            self::EMPTY_DISTRACTOR_TILE => TabEnum::TILE,
            self::EMPTY_TYPE_TILE => TabEnum::TILE,
            self::KEY_NOT_USED_IN_WORDS => TabEnum::KEY,
            self::TILE_USAGE => TabEnum::TILE,
            self::PARSE_WORD_INTO_TILES => TabEnum::WORD,
            self::PARSE_WORD_INTO_KEYS => TabEnum::WORD,
            self::MISSING_APP_ID => TabEnum::GAME_SETTINGS,
            self::SHARE_TOO_FEW_ROWS => TabEnum::GAME_SETTINGS,
            self::LARGE_GAME_AUDIO => TabEnum::GAME,
            self::LARGE_WORD_AUDIO, self::LARGE_WORD_IMAGE => TabEnum::WORD,
            self::LARGE_TILE_AUDIO => TabEnum::TILE,
            self::LARGE_SYLLABLE_AUDIO => TabEnum::SYLLABLE,
            self::LARGE_RESOURCE_IMAGE => TabEnum::RESOURCE,
        };
    }

    public function isLinkable(): bool
    {
        return match($this) {
            self::NO_KEYBOARD_KEYS => false,
            self::SHARE_TOO_FEW_ROWS => false,
            self::KEY_NOT_USED_IN_WORDS => false,
            self::TILE_USAGE => false,
            self::PARSE_WORD_INTO_TILES => false,
            self::PARSE_WORD_INTO_KEYS => false,
            self::LARGE_GAME_AUDIO => false,
            self::LARGE_WORD_AUDIO, self::LARGE_WORD_IMAGE, self::LARGE_TILE_AUDIO,
            self::LARGE_SYLLABLE_AUDIO, self::LARGE_RESOURCE_IMAGE => false,
            default => true,
        };
    }

    public function level(): ErrorLevelEnum
    {
        return match ($this) {
            self::NO_KEYBOARD_KEYS,
            self::SHARE_TOO_FEW_ROWS,
            self::MISSING_WORD_AUDIO_FILE,
            self::MISSING_WORD_IMAGE_FILE,
            self::MISSING_SYLLABLE_AUDIO_FILE,
            self::MISSING_TILE_AUDIO_FILE,
            self::COLOR_KEY,
            self::DUPLICATE_SYLLABLE,
            self::DUPLICATE_TILE,
            self::DUPLICATE_WORD,
            self::EMPTY_DISTRACTOR_SYLLABLE,
            self::EMPTY_DISTRACTOR_TILE,
            self::EMPTY_TYPE_TILE,
            self::PARSE_WORD_INTO_TILES => ErrorLevelEnum::CRITICAL,

            self::DUPLICATE_KEY,
            self::KEY_NOT_USED_IN_WORDS,
            self::PARSE_WORD_INTO_KEYS,
            self::LARGE_GAME_AUDIO,
            self::LARGE_WORD_AUDIO,
            self::LARGE_WORD_IMAGE,
            self::LARGE_TILE_AUDIO,
            self::LARGE_SYLLABLE_AUDIO,
            self::LARGE_RESOURCE_IMAGE,
            self::MISSING_APP_ID => ErrorLevelEnum::WARNING,

            self::TILE_USAGE => ErrorLevelEnum::RECOMMENDATION,
        };
    }

    public function isCritical(): bool
    {
        return $this->level() === ErrorLevelEnum::CRITICAL;
    }

}
