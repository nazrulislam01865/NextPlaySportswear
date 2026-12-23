<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            $subject = $table->string('provider_user_id');

            // Provider subjects are case-sensitive ASCII. MySQL's default
            // collations ignore case; PostgreSQL and SQLite do not.
            if (in_array(DB::connection($this->getConnection())->getDriverName(), ['mysql', 'mariadb'], true)) {
                $subject->charset('ascii')->collation('ascii_bin');
            }

            $table->timestamps();

            $table->unique(['provider', 'provider_user_id']);
            $table->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
