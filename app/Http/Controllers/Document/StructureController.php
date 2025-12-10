<?php

namespace App\Http\Controllers\Document;

use App\Http\Controllers\Controller;
use App\Models\StructureFolder;
use Illuminate\Http\Request;

class StructureController extends Controller
{
    public function index()
    {
        // $folders = StructureFolder::pluck('path')->toArray();
        $foldersCollection = StructureFolder::select('id', 'path')->get();

        // $folders = $foldersCollection->filter(function ($f) {
        //     return !is_null($f->path);
        // })->map(function ($f) {
        //     return ['id' => $f->id, 'path' => $f->path];
        // })->toArray();

        $folders = StructureFolder::select('id', 'path')->get()->map(function ($f) {
            return [
                'id' => $f->id,
                'name' => $f->name,
                'path' => $f->path
            ];
        })->toArray();
        // dd($folders);

        $tree = $this->buildTree($folders);
        // dd($tree);

        return view('documents.folderStructure', compact('tree'));
    }

    function buildTree(array $folders, string $separator = '/'): array
    {
        $tree = [];

        foreach ($folders as $folder) {
            $path = $folder['path'] ?? null;
            $id = $folder['id'] ?? null;

            if (!$path) continue;

            $parts = explode($separator, $path);
            $current = &$tree;

            foreach ($parts as $index => $part) {
                // pronađi ako postoji node sa istim imenom
                $foundIndex = null;
                foreach ($current as $i => $item) {
                    if ($item['name'] === $part) {
                        $foundIndex = $i;
                        break;
                    }
                }

                if ($foundIndex === null) {
                    // napravi novi node
                    $newNode = [
                        'id' => ($index === count($parts) - 1) ? $id : null,
                        'name' => $part,
                        'children' => []
                    ];
                    $current[] = $newNode;
                    $foundIndex = array_key_last($current);
                }

                // ako smo na poslednjem nivou, update id
                if ($index === count($parts) - 1) {
                    $current[$foundIndex]['id'] = $id;
                }

                // pređi na children
                $current = &$current[$foundIndex]['children'];
            }
        }

        return $tree;
    }
}
