<?php
// /includes/inventory_nav.php

$current_page = basename($_SERVER['PHP_SELF']);

$inventory_pages = [
    'inventory.php' => 'Manage Stock',
    'add_product.php' => 'Add Product',
    'categories.php' => 'Categories',
    'brands.php' => 'Brands'
];

// Special case for edit_product.php to highlight the 'Manage Stock' tab
$is_edit_page = ($current_page == 'edit_product.php');

?>
<div class="tab-nav">
    <?php foreach ($inventory_pages as $page => $title): ?>
        <?php
            $is_active = ($current_page == $page || ($page == 'inventory.php' && $is_edit_page));
        ?>
        <a href="<?php echo $page; ?>" class="tab-link <?php echo $is_active ? 'active' : ''; ?>"><?php echo $title; ?></a>
    <?php endforeach; ?>
</div>