<?php

namespace App\Http\Controllers;

use App\Models\Alarm;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\StructureFolder;
use Illuminate\Http\Request;

class AlarmController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // dd($request);
        $validated = $request->validate([
            'project_id' => 'required|exists:projects,id',
            'folder_path' => 'nullable|string',
            'folder_name' => 'nullable|string',
            'message' => 'required|string|max:255',
            'color' => 'nullable|string|max:20',
            'type' => 'required|string|in:system,user,critical,info',
            'users' => 'array',
            'users.*' => 'exists:users,id',
        ]);

        $project = Project::find($request['project_id']);

        $alarm = Alarm::create([
            'message' => $validated['message'],
            'color' => $validated['color'],
            'type' => $validated['type'],
            'project_id' => $validated['project_id'],
            // 'project_folder_id' => $folder?->id,
        ]);

        if (!empty($validated['users'])) {
            $alarm->users()->attach($validated['users']);
        }

        return back()->with('success', 'Alarm je uspešno dodat.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Alarm $alarm)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Alarm $alarm)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Alarm $alarm)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Alarm $alarm)
    {
        //
    }
}
