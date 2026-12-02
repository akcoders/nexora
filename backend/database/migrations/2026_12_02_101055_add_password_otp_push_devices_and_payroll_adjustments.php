<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('must_change_password')->default(false)->after('password');
            $table->timestamp('password_changed_at')->nullable()->after('must_change_password');
        });

        Schema::create('password_reset_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('otp_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'used_at']);
        });

        Schema::create('push_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('subscription_id', 64)->unique();
            $table->text('push_token')->nullable();
            $table->string('platform', 20)->default('android');
            $table->string('app_version', 30)->nullable();
            $table->boolean('opted_in')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });

        Schema::table('payroll_entries', function (Blueprint $table) {
            $table->json('statutory')->nullable()->after('deductions');
            $table->boolean('manually_adjusted')->default(false)->after('net_amount');
            $table->string('adjustment_remark', 500)->nullable()->after('manually_adjusted');
            $table->foreignId('adjusted_by')->nullable()->after('adjustment_remark')->constrained('users')->nullOnDelete();
        });

        $this->seedAppAccess();
    }

    /**
     * Mobile HR self-service becomes a permission so limited roles can be given attendance and
     * workflow only. Every existing role keeps it; the new "Office Boy" role does not get it.
     */
    private function seedAppAccess(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $permission = Permission::firstOrCreate(['name' => 'app.hr', 'guard_name' => 'web']);
        Role::query()->where('guard_name', 'web')->get()->each(fn (Role $role) => $role->givePermissionTo($permission));

        if (Role::query()->where('name', 'Office Boy')->doesntExist()) {
            Role::create(['name' => 'Office Boy', 'guard_name' => 'web'])
                ->syncPermissions(Permission::query()->whereIn('name', ['tasks.view_own'])->get());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('payroll_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('adjusted_by');
            $table->dropColumn(['statutory', 'manually_adjusted', 'adjustment_remark']);
        });
        Schema::dropIfExists('push_devices');
        Schema::dropIfExists('password_reset_otps');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'password_changed_at']);
        });
    }
};
