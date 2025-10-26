<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use GuzzleHttp\Handler\Proxy;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $projects = Project::with(['creator', 'members', 'tasks'])
            ->whereHas('members', function ($query) {
                $query->where('user_id', auth()->id());
            })
            ->orWhere('created_by', auth()->id())
            ->get();

        return ProjectResource::collection($projects);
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
    public function store(UpdateProjectRequest $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => ['required', Rule::in(['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $project = Project::create([
                ...$validated,
                'create_by' => auth()->id()
            ]);

            // Add creator as project owner
            $project->members()->attach(auth()->id(), ['role' => 'owner']);

            // Add other members if provided
            if ($request->has('members')) {
                $members = collect($request->members)->mapWithKeys(function ($memberId) {
                    return [$memberId => ['role' => 'member']];
                });
                $project->members()->attach($members);
            }
        });

        return response()->json(['message' => 'Project created successfully'], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Project $project)
    {
        $this->authorize('view', $project);

        return new ProjectResource($project->load(['creator', 'members', 'tasks.assignee']));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Project $project)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateProjectRequest $request, Project $project)
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => ['required', Rule::in(['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])],
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $project->update($validated);

        return response()->json(['message' => 'Project updated successfully']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Project $project)
    {
        $this->authorize('delete', $project);

        $project->delete();

        return response()->json(['message' => 'Project deleted successfully']);
    }

    public function addMember(UpdateProjectRequest $request, Project $project)
    {
        $this->authorize('update', $project);

        $request->validate([
            'user_id' => 'required|exists:users,id',
            'role' => ['required', Rule::in(['admin', 'member'])]
        ]);

        $project->members()->attach($request->user_id, ['role' => $request->role]);

        return response()->json(['message' => 'Member added successfully']);
    }

    public function removeMember(Project $project, $userId)
    {
        $this->authorize('update', $project);

        $project->members()->detach($userId);

        return response()->json(['message' => 'Member removed successfully']);
    }
}
