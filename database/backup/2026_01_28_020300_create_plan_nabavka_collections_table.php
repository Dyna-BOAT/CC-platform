<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('plan_nabavka_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->decimal('amount', 20, 2)->nullable();
            $table->string('currency', 10)->nullable();
            $table->date('collected_at')->nullable();
            $table->string('method')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partneri')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('plan_nabavka_collections');
    }
};
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_nabavka_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->string('invoice_number')->nullable();
            $table->decimal('amount_due', 15, 2)->nullable();
            $table->decimal('amount_paid', 15, 2)->nullable();
            $table->date('due_date')->nullable();
            $table->date('paid_at')->nullable();
            $table->string('status')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_nabavka_collections');
    }
};
