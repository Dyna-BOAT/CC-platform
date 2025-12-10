<?php

namespace App\Http\Controllers\Document;

use App\Http\Controllers\Controller;
use App\Models\File;
use Illuminate\Http\Request;

class FileController extends Controller
{
    public function getGoogleLink(Request $request)
    {
        $fileName = $request->fileName;

        if (!$fileName) {
            return response()->json(['success' => false, 'message' => 'Nije prosleđen naziv fajla']);
        }

        $file = \App\Models\File::where('name', $fileName)
            ->orWhere('name', 'like', "%{$fileName}%")
            ->first();

        if (!$file) {
            return response()->json(['success' => false, 'message' => 'Fajl nije pronađen']);
        }

        $link = "https://drive.google.com/file/d/{$file->google_file_id}/view?usp=sharing";

        return response()->json([
            'success' => true,
            'link' => $link
        ]);
    }
}
