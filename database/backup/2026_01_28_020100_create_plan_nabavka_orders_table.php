<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('plan_nabavka_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->string('order_number')->nullable();
            $table->decimal('amount', 20, 2)->nullable();
            $table->string('currency', 10)->nullable();
            $table->date('ordered_at')->nullable();
            $table->string('supplier')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partneri')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('plan_nabavka_orders');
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
        Schema::create('plan_nabavka_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_nabavka_id')->constrained('plan_nabavkas')->cascadeOnDelete();
            $table->string('order_number')->nullable();
            $table->decimal('quantity', 15, 2)->nullable();
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->decimal('total_price', 15, 2)->nullable();
            $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            $table->string('status')->nullable();
            $table->date('ordered_at')->nullable();
            $table->date('delivered_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_nabavka_orders');
    }
};
