<?php

use App\Services\Federation\GatedRemoteService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        GatedRemoteService::resendUnsent();
    }

    public function down(): void {}
};
