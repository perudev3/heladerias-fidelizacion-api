<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name'); $table->text('description')->nullable();
            $table->string('earning_type', 30)->default('amount');
            $table->decimal('amount_per_stamp', 12, 2)->default(10);
            $table->unsignedInteger('stamps_per_reward')->default(10);
            $table->json('rules')->nullable(); $table->boolean('is_active')->default(true);
            $table->timestamps(); $table->index(['business_id','is_active']);
        });
        Schema::create('customers', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name'); $table->string('phone',30); $table->string('email')->nullable();
            $table->date('birth_date')->nullable(); $table->string('status',20)->default('active');
            $table->timestamp('phone_verified_at')->nullable(); $table->timestamps();
            $table->unique(['business_id','phone']);
            $table->index(['business_id','name']);
        });
        Schema::create('customer_qr_tokens', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->char('token_hash',64)->unique(); $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable(); $table->timestamps();
            $table->index(['business_id','customer_id']);
        });
        Schema::create('loyalty_cycles', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs');
            $table->unsignedInteger('cycle_number'); $table->unsignedInteger('stamps')->default(0);
            $table->decimal('remainder_amount',12,2)->default(0);
            $table->string('status',20)->default('active');
            $table->timestamp('completed_at')->nullable(); $table->timestamp('activated_at')->nullable();
            $table->timestamp('remainder_transferred_at')->nullable(); $table->timestamps();
            $table->unique(['customer_id','program_id','cycle_number']);
            $table->index(['business_id','customer_id','status']);
        });
        Schema::create('purchases', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('idempotency_key',100); $table->decimal('amount',12,2);
            $table->decimal('eligible_amount',12,2); $table->unsignedInteger('stamps_awarded')->default(0);
            $table->string('status',20)->default('confirmed'); $table->json('details')->nullable();
            $table->timestamps(); $table->unique(['business_id','idempotency_key']);
            $table->index(['business_id','customer_id','created_at']);
        });
        Schema::create('loyalty_movements', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cycle_id')->nullable()->constrained('loyalty_cycles')->nullOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type',40); $table->integer('stamps_delta')->default(0);
            $table->decimal('amount_delta',12,2)->default(0); $table->string('description');
            $table->json('metadata')->nullable(); $table->timestamps();
            $table->index(['business_id','customer_id','created_at']);
        });
        Schema::create('rewards', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained('loyalty_programs')->cascadeOnDelete();
            $table->string('name'); $table->text('description')->nullable();
            $table->unsignedInteger('stamp_cost'); $table->unsignedInteger('stock')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
            $table->index(['business_id','program_id','is_active']);
        });
        Schema::create('redemptions', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reward_id')->constrained()->restrictOnDelete();
            $table->foreignId('cycle_id')->constrained('loyalty_cycles')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('code',40)->unique(); $table->unsignedInteger('stamps_spent');
            $table->string('status',20)->default('redeemed'); $table->timestamp('redeemed_at');
            $table->timestamps(); $table->unique(['cycle_id','reward_id']); $table->index(['business_id','customer_id']);
        });
        Schema::create('otp_codes', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('phone',30); $table->string('code_hash',64);
            $table->timestamp('expires_at'); $table->timestamp('consumed_at')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0); $table->timestamps();
            $table->index(['business_id','phone','created_at']);
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id(); $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action',100); $table->string('subject_type',100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable(); $table->json('before')->nullable();
            $table->json('after')->nullable(); $table->string('ip',45)->nullable(); $table->timestamps();
            $table->index(['business_id','created_at']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs','otp_codes','redemptions','rewards','loyalty_movements','purchases','loyalty_cycles','customer_qr_tokens','customers','loyalty_programs'] as $table) Schema::dropIfExists($table);
    }
};
