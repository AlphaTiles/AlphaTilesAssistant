<?php
namespace App\Services;

use App\Enums\FileTypeEnum;
use App\Models\File;
use App\Models\LanguagePack;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class WordFileUploadService
{
    public function handle(LanguagePack $languagePack, array $word, Rule $ruleClass, FileTypeEnum $fileTypeEnum): File
    {
        $fileModel = new File;
        $type = $fileTypeEnum->value;
        $fieldName = "{$type}File";
        if(isset($word[$fieldName])) {
            $fileRules = ["words.*.{$fieldName}" => [            
                $ruleClass,
            ]];            
            $fileValdidation = Validator::make(['words' => [$word]], $fileRules);     
                if($fileValdidation->passes()){
                    $extension = $type === FileTypeEnum::AUDIO->value
                        ? 'mp3'
                        : strtolower($word[$fieldName]->getClientOriginalExtension());
                    $filename = "word_" .  str_pad($word['id'], 3, '0', STR_PAD_LEFT) . '.' . $extension;
                    $languagePackPath = "languagepacks/{$languagePack->id}/res/raw";
                    $filePath = $word[$fieldName]->storeAs($languagePackPath, $filename, 'public');
                    $fileModel->name = $word[$fieldName]->getClientOriginalName();
                    $fileModel->type = $type;
                    $fileModel->file_path = '/storage/' . $filePath;
                    $fileModel->save();
                }           
        }

        return $fileModel;
    }
}
