<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $indexes = [
            'idx_notifications_owner_created' => [
                'notifiable_type',
                'notifiable_id',
                'created_at',
            ],
            'idx_notifications_owner_read' => [
                'notifiable_type',
                'notifiable_id',
                'read_at',
            ],
        ];

        foreach ($indexes as $name => $columns) {
            $existing = collect(
                Schema::getIndexes('notifications')
            )->first(
                fn ($index) => $index['name'] === $name
            );

            if ($existing) {
                if ($existing['columns'] !== $columns) {
                    throw new RuntimeException(
                        "Unexpected index definition: {$name}"
                    );
                }

                continue;
            }

            Schema::table(
                'notifications',
                function (Blueprint $table) use ($columns, $name) {
                    $table->index($columns, $name);
                }
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'idx_notifications_owner_created',
            'idx_notifications_owner_read',
        ] as $name) {
            if (Schema::hasIndex('notifications', $name)) {
                Schema::table(
                    'notifications',
                    function (Blueprint $table) use ($name) {
                        $table->dropIndex($name);
                    }
                );
            }
        }
    }
};
