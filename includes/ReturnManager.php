<?php

class ReturnManager
{
    private $conn;
    private $original_sale_id;
    private $items_to_return = [];
    private $new_exchange_items = [];
    private $remarks = null;
    private $user_id;

    public function __construct(mysqli $db_connection, int $original_sale_id, int $user_id)
    {
        $this->conn = $db_connection;
        $this->original_sale_id = $original_sale_id;
        $this->user_id = $user_id;
    }

    public function setRemarks(?string $remarks): void
    {
        $this->remarks = !empty($remarks) ? trim($remarks) : null;
    }

    public function addItems(array $product_ids, array $return_quantities, array $return_prices, array $return_types, array $exchange_product_ids, array $item_reasons)
    {
        foreach ($product_ids as $index => $product_id) {
            $qty = (int)$return_quantities[$index];
            if ($qty > 0) {
                $this->items_to_return[] = [
                    'product_id' => $product_id,
                    'quantity' => $qty,
                    'price_per_unit' => (float)$return_prices[$index],
                    'return_type' => !empty($exchange_product_ids) ? 'exchange' : 'refund', // Dynamically set type
                    'reason' => $item_reasons[$index]
                ];
            }
        }
    }

    public function addNewExchangeItems(array $product_ids, array $quantities): void
    {
        foreach ($product_ids as $index => $product_id) {
            $qty = (int)$quantities[$index];
            if ($qty > 0) {
                $this->new_exchange_items[] = [
                    'product_id' => (int)$product_id,
                    'quantity' => $qty,
                ];
            }
        }
    }

    public function process(): array
    {
        if (empty($this->items_to_return)) {
            throw new Exception("No items selected for return.");
        }

        // --- Get Customer ID from original sale ---
        $sale_info_stmt = $this->conn->prepare("SELECT customer_id FROM sales WHERE id = ?");
        $sale_info_stmt->bind_param("i", $this->original_sale_id);
        $sale_info_stmt->execute();
        $customer_id = $sale_info_stmt->get_result()->fetch_assoc()['customer_id'];

        // --- Calculate Financials ---
        $financials = $this->calculateFinancials();
        $total_refund_amount = $financials['total_refund'];
        $price_difference = $financials['price_difference'];

        // The net amount to be credited. If it's an exchange, this could be negative (customer owes money).
        // For now, we'll treat the credit note as representing the value of returned goods.
        // The settlement of any difference happens during approval.
        $net_credit_value = $total_refund_amount - $price_difference;

        $this->conn->begin_transaction();
        try {
            // --- Step 1: Create the main Credit Note Record with 'pending' status ---
            $cn_stmt = $this->conn->prepare("INSERT INTO credit_notes (original_sale_id, customer_id, user_id, total_refund_amount, remarks, status) VALUES (?, ?, ?, ?, ?, 'pending')");
            $cn_stmt->bind_param("iiids", $this->original_sale_id, $customer_id, $this->user_id, $net_credit_value, $this->remarks);
            $cn_stmt->execute();
            $credit_note_id = $cn_stmt->insert_id;

            // --- Step 2: Add itemized details to the credit_note_items table ---
            $cn_item_stmt = $this->conn->prepare("INSERT INTO credit_note_items (credit_note_id, product_id, quantity, price_per_unit, return_type, reason, exchange_product_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
            
            // For the new model, exchange_product_id in this table is less relevant, but we can keep it for simple cases or set to null.
            $exchange_id_placeholder = null; 
            foreach ($this->items_to_return as $item) {
                $cn_item_stmt->bind_param("iiidssi", $credit_note_id, $item['product_id'], $item['quantity'], $item['price_per_unit'], $item['return_type'], $item['reason'], $exchange_id_placeholder);
                $cn_item_stmt->execute();
            }

            // --- Step 3: Perform all stock movements ---
            $stock_restock_stmt = $this->conn->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");
            $stock_exchange_out_stmt = $this->conn->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");
            $stock_faulty_in_stmt = $this->conn->prepare("UPDATE products SET faulty_quantity = faulty_quantity + ? WHERE id = ?");

            foreach ($this->items_to_return as $item) {
                $is_faulty = $item['reason'] !== 'Personal Reason';
                // Stock for new items is handled separately now
                foreach ($this->new_exchange_items as $new_item) {
                    $stock_exchange_out_stmt->bind_param("ii", $new_item['quantity'], $new_item['product_id']);
                    $stock_exchange_out_stmt->execute();
                }
                if ($is_faulty) {
                    $stock_faulty_in_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                    $stock_faulty_in_stmt->execute();
                } else {
                    $stock_restock_stmt->bind_param("ii", $item['quantity'], $item['product_id']);
                    $stock_restock_stmt->execute();
                }
            }

            log_action('Credit Note Submitted', "Credit Note #{$credit_note_id} submitted for approval from original sale #{$this->original_sale_id}");

            $this->conn->commit();
            return ['credit_note_id' => $credit_note_id, 'net_credit_value' => $net_credit_value];

        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e; // Re-throw the exception to be caught by the calling script
        }
    }

    public function calculateFinancials(): array
    {
        $total_refund = 0;
        $new_items_cost = 0;

        // Get original sale discount ratio
        $sale_details_stmt = $this->conn->prepare("SELECT total_amount, discount_amount, discount_type FROM sales WHERE id = ?");
        $sale_details_stmt->bind_param("i", $this->original_sale_id);
        $sale_details_stmt->execute();
        $sale_details = $sale_details_stmt->get_result()->fetch_assoc();
        $original_subtotal = ($sale_details['total_amount'] ?? 0) + ($sale_details['discount_amount'] ?? 0);
        $original_discount_amount = $sale_details['discount_amount'] ?? 0;
        $discount_ratio = ($original_subtotal > 0) ? (($sale_details['discount_amount'] ?? 0) / $original_subtotal) : 0;
        $discount_type = $sale_details['discount_type'] ?? 'amount';

        // Calculate total credit from returned items
        foreach ($this->items_to_return as $item) {
            // The value of the item being returned, considering the original discount.
            $actual_price_paid = $item['price_per_unit'] - ($item['price_per_unit'] * $discount_ratio);
            $total_refund += $item['quantity'] * $actual_price_paid;
        }

        // Calculate total cost of new items for exchange
        foreach ($this->new_exchange_items as $new_item) {
            $new_item_stmt = $this->conn->prepare("SELECT sell_price FROM products WHERE id = ?");
            $new_item_stmt->bind_param("i", $new_item['product_id']);
            $new_item_stmt->execute();
            $new_item_price = $new_item_stmt->get_result()->fetch_assoc()['sell_price'] ?? 0;
            
            // For simplicity, we can choose to apply the same discount ratio or not. Let's apply it.
            $actual_new_item_cost = $new_item_price - ($new_item_price * $discount_ratio);
            $new_items_cost += $new_item['quantity'] * $actual_new_item_cost;
        }

        // The price difference is now simply the cost of new items.
        return ['total_refund' => $total_refund, 'price_difference' => $new_items_cost, 'discount_type' => $discount_type, 'original_discount_amount' => $original_discount_amount, 'status' => 'completed'];
    }
}

?>