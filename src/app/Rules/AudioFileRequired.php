<?php

namespace App\Rules;

use Illuminate\Http\Request;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Log;
use App\Services\ValidationService;

class AudioFileRequired implements Rule
{
    protected $attribute;
    protected $key;
    protected $request;
    protected $value;        
    protected $words;

    public function __construct(Request $request, ?array $words = null)
    {
        $this->request = $request;
        $this->words = $words;
    }

    public function passes($attribute, $value)
    {        
        $this->key = substr($attribute, -9);
        $this->attribute = $attribute;
        $this->value = $value;        

        if(is_array($value) && !empty($value['audioFile'])) {
            $this->key = 'audioFile';
            $value = $value['audioFile'];
        }
            
        if ($this->key != 'audioFile' && (!empty($value['audioFilename']) || !empty($value['delete']))) {
            return true;
        }

        if($this->key === 'audioFile')
        {
            if($value->getClientOriginalExtension() !== 'mp3') {
                return false;
            }

            $fileSize = $value->getSize();
            //if file is too big to be uploaded, it will return as size 0
            if($fileSize === 0 || $fileSize > ValidationService::MAX_AUDIO_BYTES) {
                return false;
            }    
            
            return true;
        }

        //not required at this stage
        return true;
    }

    public function message()
    {
        $wordKey = explode('.', $this->attribute)[1];
        $word = $this->words[$wordKey]['value'] ?? '';

        if(is_array($this->value)) {
            return [
                $this->attribute . '.audioFile' => "The audio file for {$word} must be an MP3 no larger than 50 KB (50,000 bytes)."
            ];
        }
        return "The audio file for {$word} must be an MP3 no larger than 50 KB (50,000 bytes).";
    }
}
