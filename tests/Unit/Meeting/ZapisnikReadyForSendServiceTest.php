<?php

namespace Tests\Unit\Meeting;

use App\Models\MeetingZapisnik;
use App\Services\Meeting\ZapisnikReadyForSendService;
use Tests\TestCase;

class ZapisnikReadyForSendServiceTest extends TestCase
{
    public function test_drive_folder_for_investitori_uses_mom_subfolder(): void
    {
        $service = $this->app->make(ZapisnikReadyForSendService::class);
        $zapisnik = new MeetingZapisnik(['meeting_type' => 'investitori']);

        $this->assertSame(
            ZapisnikReadyForSendService::DRIVE_FOLDER_INVESTITORI,
            $service->driveFolderPath($zapisnik)
        );
    }

    public function test_drive_folder_for_other_types_uses_mom_root(): void
    {
        $service = $this->app->make(ZapisnikReadyForSendService::class);
        $zapisnik = new MeetingZapisnik(['meeting_type' => 'koordinacioni']);

        $this->assertSame(
            ZapisnikReadyForSendService::DRIVE_FOLDER_MOM,
            $service->driveFolderPath($zapisnik)
        );
    }

    public function test_is_ready_for_send_requires_timestamp(): void
    {
        $zapisnik = new MeetingZapisnik(['status' => 'ready']);
        $this->assertFalse($zapisnik->isReadyForSend());

        $zapisnik->ready_for_send_at = now();
        $this->assertTrue($zapisnik->isReadyForSend());
        $this->assertSame('Spreman za slanje', $zapisnik->statusLabel());
    }
}
