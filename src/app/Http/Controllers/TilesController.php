<?php

namespace App\Http\Controllers;

use App\Models\Tile;
use Carbon\Language;
use App\Enums\TabEnum;
use Illuminate\Support\Arr;
use App\Models\LanguagePack;
use Illuminate\Http\Request;
use App\Models\LanguagepackConfig;
use Illuminate\Support\Facades\DB;
use App\Services\FileUploadService;
use App\Services\ValidationService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use App\Services\ParseWordsIntoTilesService;

class TilesController extends BaseItemController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(Request $request)
    {
        $this->route = 'tiles';
        $this->model = new Tile();
        $this->fileKeyname = 'tile';

        parent::__construct($request);
    }

    /**
     * Edit the language pack setup.
     *
     * @return \Illuminate\Contracts\Support\Renderable
     */
    public function edit(LanguagePack $languagePack, string $tile = null)
    {           
        $orderBy = Tile::getOrderByValue($languagePack, 'tile_orderby', 'id');
        $tiles = Tile::where('languagepackid', $languagePack->id)
        ->searchText(['value'])
        ->when(!empty($tile), function ($query) use ($tile) {
            return $query->where('value', $tile);
        })
        ->tileViewOrder($languagePack)
        ->paginate(config('pagination.default'))->withQueryString();

        $validationErrors = null;
        if(empty($tile)) {
            $validationService = (new ValidationService($languagePack));
            $validationErrors = $validationService->handle(TabEnum::TILE);    
        }

        return view('languagepack.tiles', [
            'completedSteps' => ['lang_info', 'tiles'],
            'languagePack' => $languagePack,
            'items' => $tiles,
            'pagination' => $tiles->links(),
            'validationErrors' => $validationErrors,
            'orderby' => $orderBy,
        ]);
    }

    public function store(LanguagePack $languagePack, Request $request)
    {
        $this->validateAddItems($request, $languagePack, new Tile(), 'tiles');

        $data = $request->all();
        $tiles = explode("\r\n", $data['add_items']);

        $insert = [];
        foreach($tiles as $key => $tile) {
            if(!empty($tile)) {
                $normalizedTileValue = $this->normalizeSpacePlaceholderForStorage($tile);
                $insert[$key]['languagepackid'] = $languagePack->id;
                $insert[$key]['value'] = $normalizedTileValue;
                $insert[$key]['upper'] = $this->normalizeSpacePlaceholderForStorage(mb_convert_case($tile, MB_CASE_TITLE, 'UTF-8'));
            }
        }

        Tile::insert($insert);
        
        $totalPages = ceil(Tile::where('languagepackid', $languagePack->id)->count() / 10); // Assuming 10 items per page

        return redirect("languagepack/tiles/{$languagePack->id}?page={$totalPages}");    
    }        

    public function update(LanguagePack $languagePack, Request $request)
    {
        $request->validate(['orderBy' => 'required|in:value,id']);
        $items = $request->all()['items'];   
               
        $fileRules = 'mimes:mp3|max:' . (ValidationService::MAX_AUDIO_BYTES / 1024);
        $customErrorMessage = 'The file upload failed. Please upload an MP3 no larger than 50 KB (50,000 bytes).';
        $validator = Validator::make(
            $request->all(), 
            [
                'items.*' => [
                    'required_unless:items.*.delete,1',
                ],
                'items.*.languagepackid' => ['required', 'integer'],
                'items.*.type2' => ['sometimes'],    
                'items.*.type3' => ['sometimes'],    
                'items.*.file' => $fileRules,
                'items.*.file2' => $fileRules,
                'items.*.file3' => $fileRules,
                'items.*.stage' => ['sometimes'],    
                'items.*.stage2' => ['sometimes'],    
                'items.*.stage3' => ['sometimes'],    
            ],
            [                
                'items.*.type' => '',
                'items.*.or_1' => '',
                'items.*.or_2' => '',
                'items.*.or_3' => '',
                'items.*.type2' => '',
                'items.*.type3' => '',
                'items.*.file' => $customErrorMessage,
                'items.*.file2' => $customErrorMessage,
                'items.*.file3' => $customErrorMessage,
                'items.*.stage' => '',    
                'items.*.stage2' => '',    
                'items.*.stage3' => '',    
            ]
        );

        if($validator->fails()){
            return Redirect::back()->withErrors($validator)->withInput();
        }

        LanguagepackConfig::updateOrCreate(
            ['languagepackid' => $languagePack->id, 'name' => 'tile_orderby'],
            ['value' => $request->orderBy]
        );
        $orderBy = Tile::getOrderByValue($languagePack, 'tile_orderby', 'id');

        DB::transaction(function() use($items, $fileRules, $languagePack) {
            $fileUploadService = app(FileUploadService::class);

            foreach($items as $key => $tile) {

                $fileModel1 = $fileUploadService->handle($tile, 'tile', 1, $fileRules, 'mp3');
                $removeType2 = ($tile['remove_type2'] ?? '0') === '1';
                $removeType3 = ($tile['remove_type3'] ?? '0') === '1';
                $fileModel2 = $removeType2 ? null : $fileUploadService->handle($tile, 'tile', 2, $fileRules, 'mp3');
                $fileModel3 = $removeType3 ? null : $fileUploadService->handle($tile, 'tile', 3, $fileRules, 'mp3');
                
                $updateData = [
                    'upper' => $this->normalizeSpacePlaceholderForStorage($tile['upper'] ?? null),
                    'type' => $tile['type'],
                    'stage' => $tile['stage'] ?? null,
                    'or_1' => $this->normalizeSpacePlaceholderForStorage($tile['or_1'] ?? null),
                    'or_2' => $this->normalizeSpacePlaceholderForStorage($tile['or_2'] ?? null),
                    'or_3' => $this->normalizeSpacePlaceholderForStorage($tile['or_3'] ?? null),
                    'file_id' => $tile['file_id'] ?? null,
                    'type2' => $removeType2 ? null : ($tile['type2'] ?? null),
                    'file2_id' => $removeType2 ? null : ($tile['file2_id'] ?? null),
                    'stage2' => $removeType2 ? null : ($tile['stage2'] ?? null),
                    'type3' => $removeType3 ? null : ($tile['type3'] ?? null),
                    'file3_id' => $removeType3 ? null : ($tile['file3_id'] ?? null),
                    'stage3' => $removeType3 ? null : ($tile['stage3'] ?? null),
                ];                
                
                if (isset($fileModel1->id)) {
                    $updateData['file_id'] = $fileModel1->id;
                }
                if (isset($fileModel2->id)) {
                    $updateData['file2_id'] = $fileModel2->id;
                }
                if (isset($fileModel3->id)) {
                    $updateData['file3_id'] = $fileModel3->id;
                }

                Tile::where(['id' => $tile['id'], 'languagepackid' => $languagePack->id])
                ->update($updateData);
            }
        });

        $items = $request->all()['items'];
        $deleteFlags = Arr::pluck($items, 'delete');
        if (!empty(array_filter($deleteFlags))) {
            $itemsCollection = Tile::tileViewOrder($languagePack)
                ->where('languagepackid', $languagePack->id)
                ->searchText(['value'])
                ->with(['file', 'file2', 'file3'])
                ->paginate(config('pagination.default'))->withQueryString();


            return view('languagepack.tiles', [
                'completedSteps' => ['lang_info', 'tiles'],
                'languagePack' => $languagePack,
                'items' => $itemsCollection,
                'orderby' => $orderBy,
                'pagination' => $itemsCollection->links()
            ]);
        }

        $validationService = new ValidationService($languagePack);
        $validationErrors = $validationService->handle(TabEnum::TILE);

        $itemsCollection = Tile::where('languagepackid', $languagePack->id)
            ->searchText(['value'])
            ->tileViewOrder($languagePack)
            ->with(['file', 'file2', 'file3'])
            ->paginate(config('pagination.default'))->withQueryString();

        if (!empty($validationErrors)) {
            session()->flash('validationErrors', $validationErrors);
            session()->flash('saveMessage', 'Your changes were saved, but there are still tile validation issues to fix.');

            return view('languagepack.tiles', [
                'completedSteps' => ['lang_info', 'tiles'],
                'languagePack' => $languagePack,
                'items' => $itemsCollection,
                'orderby' => $orderBy,
                'pagination' => $itemsCollection->links(),
                'validationErrors' => $validationErrors,
                'saveMessage' => 'Your changes were saved, but there are still tile validation issues to fix.',
            ]);
        }

        session()->flash('success', 'Records updated successfully');

        return redirect(url('/languagepack/tiles/' . $languagePack->id) . '?' . http_build_query(request()->query()));
    }

    public function reorder(LanguagePack $languagePack)
    {
        return view('languagepack.tiles-reorder', [
            'languagePack' => $languagePack,
            'completedSteps' => ['lang_info', 'tiles'],
            'tiles' => Tile::where('languagepackid', $languagePack->id)->appOrder()->get(),
        ]);
    }

    public function saveOrder(LanguagePack $languagePack, Request $request)
    {
        $request->validate(['order' => 'required|json', 'original_order' => 'required|json']);
        $order = json_decode($request->input('order'), true);
        $original = json_decode($request->input('original_order'), true);

        DB::transaction(function () use ($languagePack, $order, $original) {
            LanguagePack::whereKey($languagePack->id)->lockForUpdate()->firstOrFail();
            $tiles = Tile::where('languagepackid', $languagePack->id)->appOrder()->get();
            $current = $tiles->pluck('id')->map(fn ($id) => (string) $id)->all();
            if (!is_array($order) || !array_is_list($order) || !is_array($original) || !array_is_list($original)
                || collect($order)->contains(fn ($id) => !is_string($id) || !ctype_digit($id))
                || collect($original)->contains(fn ($id) => !is_string($id) || !ctype_digit($id))) {
                throw ValidationException::withMessages(['order' => __('Invalid tile order.')]);
            }
            $sortedOrder = $order;
            $sortedCurrent = $current;
            sort($sortedOrder);
            sort($sortedCurrent);
            if ($original !== $current || $sortedOrder !== $sortedCurrent) {
                throw ValidationException::withMessages(['order' => __('The tile list has changed. Reload the page and try again.')]);
            }
            $positions = $tiles->map(fn ($tile) => $tile->app_order ?? $tile->id)->all();
            foreach ($order as $index => $id) {
                Tile::where('languagepackid', $languagePack->id)->whereKey($id)->update(['app_order' => $positions[$index]]);
            }
        });

        return redirect()->route('tiles.reorder', $languagePack)->with('success', __('App Order saved.'));
    }

    public function words(string $languagePack)
    {
        $parseWordsIntoTilesService = new ParseWordsIntoTilesService($languagePack);
        $words = $parseWordsIntoTilesService->handle([]);

        return $words;
    }
}
