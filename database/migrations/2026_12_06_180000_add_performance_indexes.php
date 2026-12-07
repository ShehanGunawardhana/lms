<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->index(['institution_id', 'class_id', 'status'], 'enrollments_inst_class_status_idx');
            $table->index(['institution_id', 'student_id', 'status'], 'enrollments_inst_student_status_idx');
        });

        Schema::table('class_sessions', function (Blueprint $table): void {
            $table->index(['institution_id', 'class_id', 'date', 'status'], 'class_sessions_inst_class_date_status_idx');
        });

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->index(['institution_id', 'scanned_at'], 'attendance_records_inst_scanned_idx');
        });

        Schema::table('learning_materials', function (Blueprint $table): void {
            $table->index(['institution_id', 'class_id', 'is_printable', 'month'], 'lm_inst_class_print_month_idx');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'notifications_notifiable_read_created_idx');
        });

        Schema::connection(config('activitylog.database_connection'))->table(config('activitylog.table_name'), function (Blueprint $table): void {
            $table->index(['event', 'created_at'], 'activity_log_event_created_idx');
        });
    }

    public function down(): void
    {
        Schema::connection(config('activitylog.database_connection'))->table(config('activitylog.table_name'), function (Blueprint $table): void {
            $table->dropIndex('activity_log_event_created_idx');
        });

        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_read_created_idx');
        });

        Schema::table('learning_materials', function (Blueprint $table): void {
            $table->dropIndex('lm_inst_class_print_month_idx');
        });

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropIndex('attendance_records_inst_scanned_idx');
        });

        Schema::table('class_sessions', function (Blueprint $table): void {
            $table->dropIndex('class_sessions_inst_class_date_status_idx');
        });

        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropIndex('enrollments_inst_student_status_idx');
            $table->dropIndex('enrollments_inst_class_status_idx');
        });
    }
};
