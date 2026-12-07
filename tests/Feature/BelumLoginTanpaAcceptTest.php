<?php

namespace Tests\Feature;

use Tests\TestCase;

class BelumLoginTanpaAcceptTest extends TestCase
{
    public function test_endpoint_terproteksi_tanpa_token_dan_tanpa_accept_menghasilkan_401_belum_login(): void
    {
        $this->withHeaders(['Accept' => '*/*'])->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('status', 'gagal')
            ->assertJsonPath('code', 'BELUM_LOGIN');
    }
}
