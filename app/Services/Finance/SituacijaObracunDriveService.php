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
            ->with('rekapitulacijaStavke')
            ->get();
    }

    /**
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     * @return array{ok: bool, path: string, error: ?string}
     */
    public function syncSituacijaToDrive(
        Project $project,
        UgovorInvestitor $ugovor,
        SituacijaIzlazna $situacija,
        $situacije,
        array $options = [],
    ): array {
        if (! $project->google_refresh_token) {
            return ['ok' => false, 'path' => '', 'error' => 'Projekat nema Google Drive autorizaciju.'];
        }

        if (! in_array((string) $situacija->tip, ['privremena', 'konacna'], true)) {
            return ['ok' => false, 'path' => '', 'error' => 'Excel obračun je dostupan samo za privremenu ili konačnu situaciju.'];
        }

        $tmp = null;
        try {
            $tmp = $this->exporter->buildFileForSituacija($project, $ugovor, $situacija, $situacije, $options);
            $path = $this->resolveSituacijaDrivePath($project, $situacija);
            $disk = $this->projectStorage->getDiskForProject($project);
            $disk->put($path, file_get_contents($tmp));

            $situacija->obracun_excel_drive_path = $path;
            $situacija->save();

            return ['ok' => true, 'path' => $path, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'path' => '', 'error' => $e->getMessage()];
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function downloadSituacija(
        Project $project,
        UgovorInvestitor $ugovor,
        SituacijaIzlazna $situacija,
        $situacije,
        array $options = [],
    ): \Symfony\Component\HttpFoundation\BinaryFileResponse {
        $tmp = $this->exporter->buildFileForSituacija($project, $ugovor, $situacija, $situacije, $options);

        return response()->download($tmp, $this->situacijaFilename($situacija))->deleteFileAfterSend(true);
    }

    public function streamFromDrive(Project $project, SituacijaIzlazna $situacija): ?\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $path = $situacija->obracun_excel_drive_path;
        if (! $path || ! $project->google_refresh_token) {
            return null;
        }

        try {
            $disk = $this->projectStorage->getDiskForProject($project);
            if (! $disk->exists($path)) {
                return null;
            }

            return response()->streamDownload(function () use ($disk, $path): void {
                echo $disk->get($path);
            }, $this->situacijaFilename($situacija), [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    public function resolveSituacijaDrivePath(Project $project, SituacijaIzlazna $situacija): string
    {
        if ($situacija->obracun_excel_drive_path) {
            return $situacija->obracun_excel_drive_path;
        }

        $slug = Str::slug($situacija->naziv ?? ('situacija_' . $situacija->id), '_');
        if ($slug === '') {
            $slug = 'situacija_' . $situacija->id;
        }

        $template = config('situacija-obracun.situacija_drive_path_template');

        return str_replace('{situacija_slug}', mb_substr($slug, 0, 80), $template);
    }

    public function situacijaFilename(SituacijaIzlazna $situacija): string
    {
        $slug = Str::slug($situacija->naziv ?? ('situacija_' . $situacija->id), '_');

        return ($slug !== '' ? $slug : 'situacija_' . $situacija->id) . '_obracun.xlsx';
    }

    public function deleteSituacijaFromDrive(Project $project, SituacijaIzlazna $situacija): void
    {
        $path = $situacija->obracun_excel_drive_path;
        if (! $path || ! $project->google_refresh_token) {
            return;
        }

        try {
            $disk = $this->projectStorage->getDiskForProject($project);
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        } catch (\Throwable) {
            // Ne blokiraj brisanje situacije ako Drive nije dostupan.
        }
    }
}
