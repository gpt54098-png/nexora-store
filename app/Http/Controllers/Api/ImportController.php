<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ImportService;
use Illuminate\Http\Request;

class ImportController extends Controller
{
    public function __construct(private readonly ImportService $imports) {}

    public function preview(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480']]);

        $path = $request->file('file')->getRealPath();
        $extension = $request->file('file')->getClientOriginalExtension();
        $copy = tempnam(sys_get_temp_dir(), 'import_').'.'.$extension;
        copy($path, $copy);

        $analysis = $this->imports->analyze($copy);
        @unlink($copy);

        return response()->json($analysis);
    }

    public function commit(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:20480']]);

        $extension = $request->file('file')->getClientOriginalExtension();
        $copy = tempnam(sys_get_temp_dir(), 'import_').'.'.$extension;
        copy($request->file('file')->getRealPath(), $copy);

        $import = $this->imports->commit($copy, 'products', $request->user());
        @unlink($copy);

        return response()->json(['import' => $import], 201);
    }
}
