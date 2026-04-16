<?php

namespace App\Http\Controllers;

use App\Models\IfcModel;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class IfcModelController extends Controller
{
    private function findIfcEntryInZip(string $zipFilePath): ?string
    {
        $zip = new ZipArchive();
        $ok = $zip->open($zipFilePath);
        if ($ok !== true) {
            return null;
        }

        $entry = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = is_array($stat) ? ($stat['name'] ?? null) : null;
            if (!is_string($name) || $name === '') continue;
            if (str_ends_with(strtolower($name), '.ifc')) {
                $entry = $name;
                break;
            }
        }
        $zip->close();
        return $entry;
    }

    private function canViewIfc(Project $project): bool
    {
        $u = Auth::user();
        if (! $u) return false;
        if ($u->hasAnyRole(['admin', 'superadmin'])) return true;
        if ($u->hasAnyRole(['Koordinator projekta'])) return true;

        return $project->communicationPlan()
            ->where(function ($q) use ($u) {
                $q->where('user_id', $u->id)
                  ->orWhere('email', $u->email);
            })
            ->exists();
    }

    private function canManageIfc(Project $project): bool
    {
        $u = Auth::user();
        if (! $u) return false;
        if ($u->hasAnyRole(['admin', 'superadmin'])) return true;
        if ($u->hasAnyRole(['Koordinator projekta'])) return true;
        if ($u->hasAnyRole(['Rukovodilac sektora projektovanja'])) return true;

        // Project designer on communication matrix
        return $project->communicationPlan()
            ->where(function ($q) use ($u) {
                $q->where('user_id', $u->id)
                  ->orWhere('email', $u->email);
            })
            ->where(function ($q) {
                $q->whereRaw('LOWER(contributor_role) LIKE ?', ['%projektant%'])
                  ->orWhereRaw('LOWER(position) LIKE ?', ['%projektant%']);
            })
            ->exists();
    }

    private function assertCanManage(Project $project): void
    {
        abort_unless($this->canManageIfc($project), 403);
    }

    private function assertCanView(Project $project): void
    {
        abort_unless($this->canViewIfc($project), 403);
    }

    public function index(Project $project)
    {
        $this->assertCanView($project);

        $models = IfcModel::where('project_id', $project->id)
            ->orderByDesc('version')
            ->get();

        $canManage = $this->canManageIfc($project);
        return view('3Dmodel.manage', compact('project', 'models', 'canManage'));
    }

    public function store(Request $request, Project $project)
    {
        $this->assertCanManage($project);

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:512000', // up to ~500MB
                function ($attribute, $value, $fail) {
                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    if (!in_array($ext, ['ifc', 'ifczip', 'zip'], true)) {
                        $fail('Fajl mora imati ekstenziju .ifc, .ifczip ili .zip.');
                    }
                },
            ],
            'make_active' => ['nullable', 'boolean'],
        ]);

        $file = $request->file('file');
        $disk = 'public';

        $model = DB::transaction(function () use ($project, $file, $disk, $request) {
            $nextVersion = (int) (IfcModel::where('project_id', $project->id)->lockForUpdate()->max('version') ?? 0) + 1;

            $dir = "ifc/{$project->id}/v{$nextVersion}";
            // Keep a stable, correct extension (.ifc/.ifczip/.zip). Some servers detect IFC as octet-stream,
            // so Laravel's hashName() may end up with a wrong extension like .txt.
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if ($ext === '') {
                $ext = 'ifc';
            }
            $filename = Str::uuid()->toString() . '.' . $ext;
            $path = $file->storeAs($dir, $filename, $disk);

            $m = IfcModel::create([
                'project_id' => $project->id,
                'version' => $nextVersion,
                'original_name' => $file->getClientOriginalName(),
                'storage_disk' => $disk,
                'path' => $path,
                'uploaded_by' => Auth::id(),
                'is_active' => false,
            ]);

            if ($request->boolean('make_active') || !IfcModel::where('project_id', $project->id)->where('is_active', true)->exists()) {
                IfcModel::where('project_id', $project->id)->update(['is_active' => false]);
                $m->is_active = true;
                $m->save();
            }

            return $m;
        });

        return redirect()
            ->route('model.ifc-models.index', $project->id)
            ->with('success', "Model uploadovan (v{$model->version}).");
    }

    public function setActive(Project $project, IfcModel $model)
    {
        $this->assertCanManage($project);

        abort_unless($model->project_id === $project->id, 404);

        DB::transaction(function () use ($project, $model) {
            IfcModel::where('project_id', $project->id)->update(['is_active' => false]);
            $model->is_active = true;
            $model->save();
        });

        return redirect()
            ->route('model.ifc-models.index', $project->id)
            ->with('success', "Aktivna verzija je v{$model->version}.");
    }

    public function download(Project $project, IfcModel $model)
    {
        $this->assertCanView($project);

        abort_unless($model->project_id === $project->id, 404);
        if (!Storage::disk($model->storage_disk)->exists($model->path)) {
            abort(404);
        }

        return Storage::disk($model->storage_disk)->download($model->path, $model->original_name ?: basename($model->path));
    }

    /**
     * Return a browser-loadable IFC payload for this model.
     * - If stored as .ifc: streams the IFC file.
     * - If stored as .zip/.ifczip: streams the first .ifc found inside the archive.
     */
    public function file(Project $project, IfcModel $model)
    {
        $this->assertCanView($project);

        abort_unless($model->project_id === $project->id, 404);
        if (!Storage::disk($model->storage_disk)->exists($model->path)) {
            abort(404);
        }

        $disk = Storage::disk($model->storage_disk);
        $ext = strtolower(pathinfo((string) $model->path, PATHINFO_EXTENSION));

        $baseName = (string) (pathinfo((string) ($model->original_name ?: basename($model->path)), PATHINFO_FILENAME) ?: 'model');
        $filename = $baseName . '.ifc';

        if ($ext === 'ifc') {
            // Stream directly from the configured disk (works for local/S3/etc.)
            return response()->stream(function () use ($disk, $model) {
                $stream = $disk->readStream($model->path);
                if (!is_resource($stream)) {
                    return;
                }
                while (!feof($stream)) {
                    echo fread($stream, 1024 * 1024);
                    flush();
                }
                fclose($stream);
            }, 200, [
                'Content-Type' => 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
            ]);
        }

        if (in_array($ext, ['zip', 'ifczip'], true)) {
            // ZipArchive requires a real filesystem path. For non-local disks, download to temp first.
            $tmp = tempnam(sys_get_temp_dir(), 'ifczip_');
            abort_unless(is_string($tmp) && $tmp !== '', 500);
            $tmpZip = $tmp . '.zip';
            @rename($tmp, $tmpZip);

            try {
                $content = $disk->get($model->path);
                file_put_contents($tmpZip, $content);

                $entry = $this->findIfcEntryInZip($tmpZip);
                abort_unless(is_string($entry) && $entry !== '', 404, 'IFC fajl nije pronađen u ZIP/IFCZIP arhivi.');

                return response()->stream(function () use ($tmpZip, $entry) {
                    $zip = new ZipArchive();
                    $ok = $zip->open($tmpZip);
                    if ($ok !== true) {
                        return;
                    }
                    $stream = $zip->getStream($entry);
                    if (!is_resource($stream)) {
                        $zip->close();
                        return;
                    }
                    while (!feof($stream)) {
                        echo fread($stream, 1024 * 1024);
                        flush();
                    }
                    fclose($stream);
                    $zip->close();
                }, 200, [
                    'Content-Type' => 'application/octet-stream',
                    'Content-Disposition' => 'inline; filename="' . addslashes($filename) . '"',
                ]);
            } finally {
                try { @unlink($tmpZip); } catch (\Throwable $e) {}
            }
        }

        abort(404);
    }

    public function destroy(Project $project, IfcModel $model)
    {
        $this->assertCanManage($project);

        abort_unless($model->project_id === $project->id, 404);

        DB::transaction(function () use ($project, $model) {
            $wasActive = (bool) $model->is_active;

            try {
                Storage::disk($model->storage_disk)->delete($model->path);
            } catch (\Throwable $e) {
                // ignore storage errors; record will still be deleted
            }

            $model->delete();

            if ($wasActive) {
                $next = IfcModel::where('project_id', $project->id)->orderByDesc('version')->first();
                if ($next) {
                    IfcModel::where('project_id', $project->id)->update(['is_active' => false]);
                    $next->is_active = true;
                    $next->save();
                }
            }
        });

        return redirect()
            ->route('model.ifc-models.index', $project->id)
            ->with('success', 'Verzija je obrisana.');
    }
}

