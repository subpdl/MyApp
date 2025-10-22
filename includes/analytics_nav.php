<?php
// /includes/analytics_nav.php

$current_page = basename($_SERVER['PHP_SELF']);

$analytics_pages = [
    'analytics.php' => 'Performance Analytics',
    'reports_by_category_brand.php' => 'Category & Brand Report',
    'eod_report.php' => 'EOD Report'
];

?>
<div class="tab-nav">
    <?php foreach ($analytics_pages as $page => $title): ?>
        <a href="<?php echo $page; ?>" class="tab-link <?php echo ($current_page == $page) ? 'active' : ''; ?>"><?php echo $title; ?></a>
    <?php endforeach; ?>
</div>