<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/** Kunci withoutOverlapping yang tersisa akibat server mati harus berakhir sendiri dalam hitungan jam, bukan 24 jam bawaan. */
class KetahananJadwalTest extends TestCase
{
    public function test_kelima_tugas_terdaftar_dengan_masa_kunci_pendek(): void
    {
        $events = app(Schedule::class)->events();
        $this->assertCount(5, $events);

        foreach ($events as $event) {
            $this->assertTrue($event->withoutOverlapping, "{$event->command} tanpa withoutOverlapping");
            $this->assertLessThanOrEqual(120, $event->expiresAt, "{$event->command} masa kunci {$event->expiresAt} menit terlalu lama");
        }
    }
}
