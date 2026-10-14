<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dtr_shifts', function (Blueprint $table) {
            $table->dropUnique('dtr_shifts_name_unique');
        });

        Schema::table('dtr_shifts', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('created_by')
                ->constrained('departments')->cascadeOnDelete();
            $table->unique(['department_id', 'name'], 'dtr_shifts_dept_name_unique');
        });

        $this->assignExistingHeadShifts();
    }

    public function down(): void
    {
        Schema::table('dtr_shifts', function (Blueprint $table) {
            $table->dropUnique('dtr_shifts_dept_name_unique');
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::table('dtr_shifts', function (Blueprint $table) {
            $table->unique('name');
        });
    }

    private function assignExistingHeadShifts(): void
    {
        $adminIds = Permission::query()->where('name', 'dtr.manage')->exists()
            ? User::permission('dtr.manage')->pluck('users.id')->all()
            : [];

        $heads = DB::table('users')
            ->join('departments', 'departments.head_employee_id', '=', 'users.employee_id')
            ->whereNotIn('users.id', $adminIds)
            ->groupBy('users.id')
            ->havingRaw('COUNT(departments.id) = 1')
            ->select('users.id as user_id', DB::raw('MIN(departments.id) as department_id'))
            ->get();

        foreach ($heads as $head) {
            DB::table('dtr_shifts')
                ->where('created_by', $head->user_id)
                ->where('is_default', false)
                ->update(['department_id' => $head->department_id]);
        }
    }
};