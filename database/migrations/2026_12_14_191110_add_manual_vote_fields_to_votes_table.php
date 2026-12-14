<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->string('source')->default('mpesa')->after('guest_phone'); // mpesa | manual | dummy
            $table->string('payer_name')->nullable()->after('source');
            $table->string('payer_phone')->nullable()->after('payer_name');
            $table->string('payment_method')->nullable()->after('payer_phone'); // bank | cash | other
            $table->text('notes')->nullable()->after('payment_method');
            $table->foreignId('awarded_by')->nullable()->after('notes')
                  ->constrained('users')->nullOnDelete();
        });

        // Backfill existing rows so filter works immediately.
        DB::table('votes')->where('guest_phone', 'DUMMY')->update(['source' => 'dummy']);
        DB::table('votes')->where('guest_phone', 'MANUAL')->update(['source' => 'manual']);
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table) {
            $table->dropForeign(['awarded_by']);
            $table->dropColumn([
                'source', 'payer_name', 'payer_phone',
                'payment_method', 'notes', 'awarded_by',
            ]);
        });
    }
};
