<?php

namespace App\Services\Finance;

use App\Http\Adapter\ProjectStorage;
use App\Models\Project;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorInvestitor;
use Illuminate\Support\Str;

class SituacijaObracunDriveService
{
    public function __construct(
        private readonly SituacijaObracunExcelExporter $exporter,
        private readonly ProjectStorage $projectStorage,
    ) {}

    /**
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     * @return array{ok: bool, path: string, error: ?string}
     */
    public function syncToDrive(
        Project $project,
        UgovorInvestitor $ugovor,
        $situacije,
        array $options = [],
    ): array {
        if (! $project->google_refresh_token) {
            return ['ok' => false, 'path' => '', 'error' => 'Projekat nema Google Drive autorizaciju.'];
        }

        $tmp = null;
        try {
            $tmp = $this->exporter->buildFile($project, $ugovor, $situacije, $options);
            $path = $this->resolveDrivePath($project);
            $disk = $this->projectStorage->getDiskForProject($project);
            $disk->put($path, file_get_contents($tmp));

            $project->situacija_obracun_drive_path = $path;
            $project->save();

            return ['ok' => true, 'path' => $path, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'path' => '', 'error' => $e->getMessage()];
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     */
    public function download(
        Project $project,
        UgovorInvestitor $ugovor,
        $situacije,
        array $options = [],
    ): \Symfony\Component\HttpFoundation\BinaryFileResponse {
        $tmp = $this->exporter->buildFile($project, $ugovor, $situacije, $options);
        $filename = $this->filename($project);

        return response()->download($tmp, $filename)->deleteFileAfterSend(true);
    }

    public function resolveDrivePath(Project $project): string
    {
        if ($project->situacija_obracun_drive_path) {
            return $project->situacija_obracun_drive_path;
        }

        $slug = Str::slug($project->zavodni_broj ?? $project->name ?? 'projekat', '_');
        $template = config('situacija-obracun.drive_path_template');

        return str_replace('{zavodni_broj}', $slug, $template);
    }

    public function filename(Project $project): string
    {
        $slug = Str::slug($project->zavodni_broj ?? $project->name ?? 'projekat', '_');

        return $slug . '_obracun_situacija.xlsx';
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, SituacijaIzlazna>
     */
    public function situacijeZaUgovor(Project $project, UgovorInvestitor $ugovor)
    {
        return SituacijaIzlazna::where('project_id', $project->id)
            ->where('ugovor_investitor_id', $ugovor->id)
            ->get();
    }
}
