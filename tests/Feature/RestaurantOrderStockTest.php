<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Lodge;
use App\Models\Payment;
use App\Models\RestaurantOrder;
use App\Models\RestaurantOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantOrderStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_restaurant_order_deducts_menu_item_stock(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'cashier']));

        $menuItem = MenuItem::create([
            'name' => 'Soda',
            'category' => 'Drinks',
            'price' => 2000,
            'stock_quantity' => 10,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);

        $response = $this->post(route('restaurant-orders.store'), [
            'order_date' => now()->toDateString(),
            'customer_type' => 'Walk-in customer',
            'walk_in_customer_name' => 'Walk-in Guest',
            'payment_method' => 'Cash',
            'paid_amount' => 4000,
            'menu_item_id' => [$menuItem->id],
            'quantity' => [2],
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame(8, $menuItem->fresh()->stock_quantity);
    }

    public function test_restaurant_order_cannot_exceed_available_stock(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'cashier']));

        $menuItem = MenuItem::create([
            'name' => 'Water',
            'category' => 'Drinks',
            'price' => 1000,
            'stock_quantity' => 1,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);

        $response = $this->post(route('restaurant-orders.store'), [
            'order_date' => now()->toDateString(),
            'customer_type' => 'Walk-in customer',
            'walk_in_customer_name' => 'Walk-in Guest',
            'payment_method' => 'Cash',
            'paid_amount' => 2000,
            'menu_item_id' => [$menuItem->id],
            'quantity' => [2],
        ]);

        $response->assertSessionHasErrors('quantity');
        $this->assertSame(1, $menuItem->fresh()->stock_quantity);
    }

    public function test_removing_an_order_line_restores_its_stock_and_recalculates_the_order(): void
    {
        $lodge = Lodge::create(['name' => 'Removal Test Lodge']);
        $manager = User::factory()->create([
            'role' => 'hotel_manager',
            'lodge_id' => $lodge->id,
        ]);
        $this->actingAs($manager);

        $keptItem = MenuItem::create([
            'lodge_id' => $lodge->id,
            'name' => 'Soda',
            'category' => 'Drinks',
            'price' => 2000,
            'stock_quantity' => 8,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);
        $removedItem = MenuItem::create([
            'lodge_id' => $lodge->id,
            'name' => 'Juice',
            'category' => 'Drinks',
            'price' => 5000,
            'stock_quantity' => 4,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);

        $order = RestaurantOrder::create([
            'order_number' => 'ORD-REMOVAL-TEST',
            'order_date' => now()->toDateString(),
            'lodge_id' => $lodge->id,
            'customer_type' => 'Walk-in customer',
            'walk_in_customer_name' => 'Test guest',
            'status' => 'Pending',
            'payment_status' => 'Unpaid',
            'payment_method' => 'Cash',
            'subtotal' => 9000,
            'paid_amount' => 0,
            'balance_amount' => 9000,
            'created_by' => $manager->id,
        ]);

        $keptLine = RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id,
            'menu_item_id' => $keptItem->id,
            'quantity' => 2,
            'unit_price' => 2000,
            'total_price' => 4000,
        ]);
        $removedLine = RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id,
            'menu_item_id' => $removedItem->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'total_price' => 5000,
        ]);

        StockMovement::create([
            'lodge_id' => $lodge->id,
            'menu_item_id' => $keptItem->id,
            'type' => 'sale',
            'quantity' => 2,
            'stock_before' => 10,
            'stock_after' => 8,
            'unit_price' => 2000,
            'reference_type' => RestaurantOrder::class,
            'reference_id' => $order->id,
            'movement_date' => today(),
            'created_by' => $manager->id,
        ]);
        StockMovement::create([
            'lodge_id' => $lodge->id,
            'menu_item_id' => $removedItem->id,
            'type' => 'sale',
            'quantity' => 1,
            'stock_before' => 5,
            'stock_after' => 4,
            'unit_price' => 5000,
            'reference_type' => RestaurantOrder::class,
            'reference_id' => $order->id,
            'movement_date' => today(),
            'created_by' => $manager->id,
        ]);

        $response = $this->put(route('restaurant-orders.update', $order), [
            'status' => 'Pending',
            'menu_item_id' => [$keptItem->id],
            'quantity' => [3],
            'unit_price' => [2000],
            'order_item_id' => [$keptLine->id],
        ]);

        $response->assertRedirect(route('restaurant-orders.index'));
        $response->assertSessionHasNoErrors();
        $this->assertSame(7, $keptItem->fresh()->stock_quantity);
        $this->assertSame(5, $removedItem->fresh()->stock_quantity);
        $this->assertSame('6000.00', $order->fresh()->subtotal);
        $this->assertSame('6000.00', $order->fresh()->balance_amount);
        $this->assertSame('Unpaid', $order->fresh()->payment_status);
        $this->assertDatabaseHas('restaurant_order_items', [
            'restaurant_order_id' => $order->id,
            'menu_item_id' => $keptItem->id,
            'quantity' => 3,
            'total_price' => 6000,
        ]);
        $this->assertDatabaseMissing('restaurant_order_items', ['id' => $removedLine->id]);
        $this->assertDatabaseMissing('stock_movements', [
            'menu_item_id' => $removedItem->id,
            'reference_type' => RestaurantOrder::class,
            'reference_id' => $order->id,
            'type' => 'sale',
        ]);
    }

    public function test_removal_updates_stock_and_keeps_payments_when_total_falls_below_amount_received(): void
    {
        $lodge = Lodge::create(['name' => 'Paid Removal Test Lodge']);
        $manager = User::factory()->create([
            'role' => 'hotel_manager',
            'lodge_id' => $lodge->id,
        ]);
        $this->actingAs($manager);

        $keptItem = MenuItem::create([
            'lodge_id' => $lodge->id,
            'name' => 'Soda',
            'category' => 'Drinks',
            'price' => 2000,
            'stock_quantity' => 8,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);
        $removedItem = MenuItem::create([
            'lodge_id' => $lodge->id,
            'name' => 'Juice',
            'category' => 'Drinks',
            'price' => 5000,
            'stock_quantity' => 4,
            'low_stock_quantity' => 3,
            'is_available' => true,
        ]);
        $order = RestaurantOrder::create([
            'order_number' => 'ORD-PAID-REMOVAL-TEST',
            'order_date' => now()->toDateString(),
            'lodge_id' => $lodge->id,
            'customer_type' => 'Walk-in customer',
            'walk_in_customer_name' => 'Test guest',
            'status' => 'Pending',
            'payment_status' => 'Partial',
            'payment_method' => 'Cash',
            'subtotal' => 9000,
            'paid_amount' => 5000,
            'balance_amount' => 4000,
            'created_by' => $manager->id,
        ]);
        $keptLine = RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id,
            'menu_item_id' => $keptItem->id,
            'quantity' => 2,
            'unit_price' => 2000,
            'total_price' => 4000,
        ]);
        $removedLine = RestaurantOrderItem::create([
            'restaurant_order_id' => $order->id,
            'menu_item_id' => $removedItem->id,
            'quantity' => 1,
            'unit_price' => 5000,
            'total_price' => 5000,
        ]);
        Payment::create([
            'payment_number' => 'PAY-PAID-REMOVAL-TEST',
            'payable_type' => RestaurantOrder::class,
            'payable_id' => $order->id,
            'restaurant_order_id' => $order->id,
            'amount' => 5000,
            'payment_method' => 'Cash',
            'status' => 'Paid',
            'received_by' => $manager->id,
            'paid_at' => now(),
        ]);

        $response = $this->put(route('restaurant-orders.update', $order), [
            'status' => 'Pending',
            'menu_item_id' => [$keptItem->id],
            'quantity' => [2],
            'unit_price' => [2000],
            'order_item_id' => [$keptLine->id],
        ]);

        $response->assertRedirect(route('restaurant-orders.index'));
        $response->assertSessionHasNoErrors();
        $this->assertSame(8, $keptItem->fresh()->stock_quantity);
        $this->assertSame(5, $removedItem->fresh()->stock_quantity);
        $this->assertSame('4000.00', $order->fresh()->subtotal);
        $this->assertSame('5000.00', $order->fresh()->paid_amount);
        $this->assertSame('0.00', $order->fresh()->balance_amount);
        $this->assertSame('Paid', $order->fresh()->payment_status);
        $this->assertSame('5000.00', $order->payments()->firstOrFail()->amount);
        $this->assertSame(1, $order->items()->count());
        $this->assertDatabaseMissing('restaurant_order_items', ['id' => $removedLine->id]);
    }
}
