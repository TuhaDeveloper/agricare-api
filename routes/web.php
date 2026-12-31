<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

/**
 * One-time browser migration route for shared hosting without terminal access.
 * Remove this route after running the migration on live.
 */
Route::get('/maintenance/migrate', function (Request $request) {
    $expected = '1ccd666506cd55006f8071a516c3c6cd';
    $provided = trim((string) $request->query('key', ''));

    if ($provided === '' || ! hash_equals($expected, $provided)) {
        return response()->json([
            'ok' => false,
            'message' => 'Invalid or missing deploy key.',
        ], 403);
    }

    try {
        $exitCode = Artisan::call('migrate', ['--force' => true]);
        $migrateOutput = trim(Artisan::output());

        $clearOutput = null;
        if ($request->boolean('clear')) {
            Artisan::call('optimize:clear');
            $clearOutput = trim(Artisan::output());
        }

        if ($request->wantsJson()) {
            return response()->json([
                'ok' => $exitCode === 0,
                'exitCode' => $exitCode,
                'migrateOutput' => $migrateOutput,
                'clearOutput' => $clearOutput,
            ]);
        }

        $text = "=== Migrate (exit: {$exitCode}) ===\n{$migrateOutput}\n";
        if ($clearOutput !== null) {
            $text .= "\n=== Optimize Clear ===\n{$clearOutput}\n";
        }

        return response($text, 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    } catch (\Throwable $e) {
        return response()->json([
            'ok' => false,
            'message' => $e->getMessage(),
        ], 500);
    }
});
