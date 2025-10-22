<?php

class Product
{
    public ?int $id = null;
    public string $name;
    public ?string $sku = null;
    public int $quantity = 0;
    public int $faulty_quantity = 0;
    public float $buy_price = 0.0;
    public float $sell_price = 0.0;
    public ?int $category_id = null;
    public ?int $brand_id = null;
    public ?string $specifications = null;

    // We can add methods here in the future, for example:
    // public function getProfitMargin(): float
    // {
    //     if ($this->sell_price == 0) return 0;
    //     return (($this->sell_price - $this->buy_price) / $this->sell_price) * 100;
    // }
}

?>