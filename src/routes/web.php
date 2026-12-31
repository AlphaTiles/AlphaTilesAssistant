<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ItemsController;
use App\Http\Controllers\TilesController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\SocialController;
use App\Http\Controllers\KeyboardController;
use App\Http\Controllers\WordlistController;
use App\Http\Controllers\MediaImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DuplicateLanguagePackController;
use App\Http\Controllers\GamesController;
use App\Http\Controllers\NotesController;
use App\Http\Controllers\ResourcesController;
use App\Http\Controllers\SyllablesController;
use App\Http\Controllers\GoogleDriveController;
use App\Http\Controllers\GameSettingsController;
use App\Http\Controllers\LanguageInfoController;
use App\Http\Controllers\LanguagePackController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\ExportsCsvController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get('/', function () {
    return view('welcome');
})->middleware('guest');

Route::get('/locale/{locale}', function (string $locale) {
    if (array_key_exists($locale, config('app.available_locales'))) {
        session(['locale' => $locale]);
    }

    return redirect()->back();
})->name('locale.switch');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/admin/languagepacks', [AdminController::class, 'languagePacks'])->name('admin.languagepacks');
    Route::post('/admin/languagepacks/{languagepack}/owner/{user}', [AdminController::class, 'transferOwnership'])->name('admin.languagepacks.transferOwnership');
});

Route::middleware(['auth', 'authorize.languagepack'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');    
    
    Route::get('/languagepack/users/{languagepack}', [LanguagePackController::class, 'users'])
        ->name('languagepack.users');
        Route::post('/languagepack/{languagepack}/users', [LanguagePackController::class, 'addUser'])
            ->name('languagepack.addUser');

    Route::delete('/languagepack/{languagepack}/users/{user}', [LanguagePackController::class, 'removeUser'])
        ->name('languagepack.removeUser');


    Route::get('languagepack/duplicate/{languagePack}', [DuplicateLanguagePackController::class, 'create'])->name('languagepack.duplicate');
    Route::post('languagepack/duplicate/{languagePack}', [DuplicateLanguagePackController::class, 'store'])->name('languagepack.duplicate.store');
    Route::get('languagepack/create', [LanguageInfoController::class, 'create']);
    Route::post('languagepack/edit', [LanguageInfoController::class, 'store']);
    Route::post('languagepack/edit/{id}', [LanguageInfoController::class, 'store']);       
    Route::delete('languagepack/delete/{languagePack}', [LanguageInfoController::class, 'destroy']);
    Route::get('languagepack/edit/{languagePack}', [LanguageInfoController::class, 'edit']);
    Route::get('languagepack/remove/{languagePack}/{user}', [LanguageInfoController::class, 'removeCollaborator']);    

    Route::get('languagepack/tiles/{languagePack}', [TilesController::class, 'edit']);
    Route::get('languagepack/tiles/{languagePack}/reorder', [TilesController::class, 'reorder'])->name('tiles.reorder');
    Route::post('languagepack/tiles/{languagePack}/reorder', [TilesController::class, 'saveOrder'])->name('tiles.reorder.save');
    Route::get('languagepack/tiles/{languagePack}/{tile}', [TilesController::class, 'edit']);
    Route::post('languagepack/tiles/{languagePack}', [TilesController::class, 'store']);
    Route::patch('languagepack/tiles/{languagePack}', [TilesController::class, 'update'])->name('update-tiles');
    Route::delete('languagepack/tiles/{languagePack}', [TilesController::class, 'delete'])->name('delete-tiles');
    
    Route::get('languagepack/items/{languagePack}/download/{filename}', [ItemsController::class, 'downloadFile']);
    
    Route::post('languagepack/wordlist/{languagePack}', [WordlistController::class, 'store']);
    Route::get('languagepack/media-import/{languagePack}', [MediaImportController::class, 'create'])->name('languagepack.media-import.create');
    Route::post('languagepack/media-import/{languagePack}', [MediaImportController::class, 'store'])->name('languagepack.media-import.store');
    Route::get('languagepack/media-import/{languagePack}/status/{jobId}', [MediaImportController::class, 'status'])->name('languagepack.media-import.status');
    Route::get('languagepack/word-media-import/{languagePack}', [MediaImportController::class, 'create'])->name('languagepack.word-media.create');
    Route::post('languagepack/word-media-import/{languagePack}', [MediaImportController::class, 'store'])->name('languagepack.word-media.store');
    Route::get('languagepack/word-media-import/{languagePack}/status/{jobId}', [MediaImportController::class, 'status'])->name('languagepack.word-media.status');
    Route::get('languagepack/wordlist/{languagePack}', [WordlistController::class, 'edit']);
    Route::get('languagepack/wordlist/{languagePack}/{word}', [WordlistController::class, 'edit']);
    Route::patch('languagepack/wordlist/{languagePack}', [WordlistController::class, 'update']);
    Route::delete('languagepack/wordlist/{languagePack}', [WordlistController::class, 'delete']);

    Route::post('languagepack/keyboard/{languagePack}', [KeyboardController::class, 'store']);
    Route::get('languagepack/keyboard/{languagePack}', [KeyboardController::class, 'edit']);
    Route::get('languagepack/keyboard/{languagePack}/{key}', [KeyboardController::class, 'edit']);
    Route::patch('languagepack/keyboard/{languagePack}', [KeyboardController::class, 'update']);
    Route::delete('languagepack/keyboard/{languagePack}', [KeyboardController::class, 'delete']);

    Route::get('languagepack/resources/{languagePack}', [ResourcesController::class, 'edit']);
    Route::post('languagepack/resources/{languagePack}', [ResourcesController::class, 'store']);
    Route::patch('languagepack/resources/{languagePack}', [ResourcesController::class, 'update']);
    Route::delete('languagepack/resources/{languagePack}', [ResourcesController::class, 'delete']);    

    Route::get('languagepack/syllables/{languagePack}', [SyllablesController::class, 'edit']);
    Route::get('languagepack/syllables/{languagePack}/{syllable}', [SyllablesController::class, 'edit']);
    Route::post('languagepack/syllables/{languagePack}', [SyllablesController::class, 'store']);
    Route::patch('languagepack/syllables/{languagePack}', [SyllablesController::class, 'update']);
    Route::delete('languagepack/syllables/{languagePack}', [SyllablesController::class, 'delete']);    

    Route::post('languagepack/game_settings/{languagePack}', [GameSettingsController::class, 'update']);
    Route::get('languagepack/game_settings/{languagePack}', [GameSettingsController::class, 'edit']);

    Route::get('languagepack/games/{languagePack}', [GamesController::class, 'edit']);
    Route::get('languagepack/games/{languagePack}/{game}', [GamesController::class, 'edit']);
    Route::post('languagepack/games/{languagePack}', [GamesController::class, 'store']);
    Route::patch('languagepack/games/{languagePack}', [GamesController::class, 'update'])->name('update-games');;
    Route::delete('languagepack/games/{languagePack}', [GamesController::class, 'delete'])->name('delete-games');;

    Route::post('api/games/{game}/move', [GamesController::class, 'swapDoor']);

    Route::get('languagepack/notes/{languagePack}', [NotesController::class, 'edit']);
    Route::post('languagepack/notes/{languagePack}', [NotesController::class, 'store']);
    Route::patch('languagepack/notes/{languagePack}', [NotesController::class, 'update']);
    Route::delete('languagepack/notes/{languagePack}', [NotesController::class, 'delete']);

    Route::post('languagepack/export/{languagePack}/apk', [\App\Http\Controllers\AndroidBuildController::class, 'store'])->name('android.build');
    Route::get('languagepack/export/{languagePack}/apk/{buildId}', [\App\Http\Controllers\AndroidBuildController::class, 'status'])->name('android.status');
    Route::get('languagepack/export/{languagePack}/apk/{buildId}/download', [\App\Http\Controllers\AndroidBuildController::class, 'download'])->name('android.download');

    Route::get('languagepack/export/{languagePack}', [ExportController::class, 'show']);    
    Route::post('languagepack/export/{languagePack}', [ExportController::class, 'store']);  
    Route::post('languagepack/export/{languagePack}/cancel', [GoogleDriveController::class, 'cancelExport']);
    
    Route::get('drive/folders', [GoogleDriveController::class, 'browseDriveFolders']);
    Route::get('drive/shared-drives', [GoogleDriveController::class, 'browseDriveSharedDrives']);
    Route::post('drive/folders', [GoogleDriveController::class, 'createDriveFolder']);
    Route::get('drive/import', [GoogleDriveController::class, 'import'])->name('drive.import');    
    Route::get('drive/export/{languagePack}', [GoogleDriveController::class, 'export'])->name('drive.export');    
});

Auth::routes(['register' => false]);
Route::get('/login/google', [SocialController::class, 'redirect'])->name('redirect');
Route::get('/login/google/callback', [SocialController::class, 'callback'])->name('callback');
Route::get('/exports.csv', [ExportsCsvController::class, 'download'])->name('exports.csv');
