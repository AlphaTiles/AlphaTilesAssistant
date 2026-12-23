<?php

namespace App\Rules;

use Illuminate\Http\Request;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Support\Facades\Log;
use App\Services\ValidationService;

class ImageFileRequired implements Rule
{
    protected $attribute;
    protected $key;
    protected $request;
    protected $value;
    protected $file;    
    protected $validImageDimensionInKb = 512;        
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

        if(is_array($value) && !empty($value['imageFile'])) {
            $this->key = 'imageFile';
            $value = $value['imageFile'];
        }

        $this->file = $value;

        if ($this->key != 'imageFile' && (!empty($value['imageFilename']) || !empty($value['delete']))) {
            return true;
        }

        if($this->key === 'imageFile')
        {
            if(!$this->hasSupportedImageExtension($value)) {
                return false;
            }

            $fileSize = $value->getSize();
            //if file is too big to be uploaded, it will return as size 0
            if($fileSize === 0 || $fileSize > ValidationService::MAX_IMAGE_BYTES) {
                return false;
            }    

            if(!$this->isValidImage()) {
                return false;
            }


            if(!$this->isValidDimensions()) {
                // record a non-blocking warning so upload proceeds
                try {
                    $wordKey = explode('.', $this->attribute)[1] ?? '';
                    $word = $this->words[$wordKey]['value'] ?? 'the item';
                    session()->push('image_warnings', "The dimensions of the image file for {$word} should be {$this->validImageDimensionInKb}x{$this->validImageDimensionInKb}px.");
                } catch (\Exception $e) {
                    Log::warning('Could not add image dimension warning to session: ' . $e->getMessage());
                }

                // do NOT return false — allow upload to continue
            }
            
            return true;
        }
        
        //not required
        return true;
    }

    public function message()
    {
        $errorMessage = "";

        $wordKey = explode('.', $this->attribute)[1];
        $word = $this->words[$wordKey]['value'] ?? '';

        if(is_array($this->value)) {
            $errorMessage = "An image file is required for {$word}. It must be of the png type.";    
        }

        if(!is_array($this->file)) {
            $fileSize = $this->file->getSize();
            if(!$this->hasSupportedImageExtension($this->file)) {
                $errorMessage = "The image file for {$word} must be a png or jpg file.";
            } elseif($fileSize === 0 || $fileSize > ValidationService::MAX_IMAGE_BYTES) {
                $errorMessage = "The image file for {$word} must be no larger than 300 KB (300,000 bytes).";
            }
            elseif(!$this->isValidDimensions()) {
                $errorMessage = "The dimensions of the image file have to be {$this->validImageDimensionInKb}x{$this->validImageDimensionInKb}px.";
            }    
        }

        return [
            $this->attribute . '.imageFile' =>  $errorMessage
        ];                        
    }

     protected function isValidImage(): bool
    {
        if(!$this->hasSupportedImageExtension($this->file)) {
            return false;
        }

        $size = @getimagesize($this->file);
        if(!$size || !isset($size[0], $size[1])) {
            return false;
        }

        return true;
    }

    protected function hasSupportedImageExtension($file): bool
    {
        return in_array(strtolower($file->getClientOriginalExtension()), ['png', 'jpg', 'jpeg'], true);
    }

    protected function isValidDimensions(): bool
    {
        $size = @getimagesize($this->file);
        if(!$size || !isset($size[0], $size[1])) {
            return false;
        }

        // invalid if either width or height doesn't match expected
        if($size[0] !== $this->validImageDimensionInKb || $size[1] !== $this->validImageDimensionInKb) {
            return false;
        }

        return true;
    }
}
