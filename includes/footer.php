<?php
// /path/to/your/project/computer_shop/includes/footer.php
?>
        </div> <!-- end main-content -->
    </div> <!-- end app-container -->

    <footer class="main-footer">
        <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?>. All Rights Reserved.</p>
    </footer>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Sidebar Toggle Logic ---
    const sidebarToggle = document.getElementById('sidebar-toggle');
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            document.body.classList.toggle('sidebar-collapsed');
        });
    }

    // --- Submenu Accordion Logic ---
    const submenuToggles = document.querySelectorAll('.sidebar-menu .has-submenu > a');
    submenuToggles.forEach(toggle => {
        toggle.addEventListener('click', function(e) {
            e.preventDefault();
            const clickedParentLi = this.parentElement;

            // Accordion behavior: close other open submenus
            document.querySelectorAll('.sidebar-menu .has-submenu.open').forEach(openSubmenu => {
                if (openSubmenu !== clickedParentLi) {
                    openSubmenu.classList.remove('open');
                }
            });

            // Toggle the clicked submenu
            clickedParentLi.classList.toggle('open');
        });
    });

    // --- Notification Dropdown Logic ---
    const bell = document.getElementById('notification-bell');
    const dropdown = document.getElementById('notification-dropdown');

    if (bell && dropdown) {
        bell.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            dropdown.classList.toggle('active');
        });

        document.addEventListener('click', function(e) {
            if (dropdown.classList.contains('active') && !bell.contains(e.target) && !dropdown.contains(e.target)) {
                dropdown.classList.remove('active');
            }
        });
    }

    // --- Generic Modal Closing Logic ---
    // Use event delegation on the body to handle clicks on dynamically added elements
    document.body.addEventListener('click', function(e) {
        // If a close button is clicked
        if (e.target.classList.contains('close-modal-btn')) {
            e.target.closest('.modal-overlay')?.classList.remove('active');
        }
        // If the modal overlay background is clicked
        if (e.target.classList.contains('modal-overlay')) {
            e.target.classList.remove('active');
        }
    });

    // --- Centralized Quick Date Range Filter Logic ---
    document.querySelectorAll('.date-range-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const range = this.dataset.range;
            let startDate, endDate;
            const today = new Date();

            switch (range) {
                case 'today':
                    startDate = endDate = today.toISOString().split('T')[0];
                    break;
                case 'yesterday':
                    const yesterday = new Date(today);
                    yesterday.setDate(yesterday.getDate() - 1);
                    startDate = endDate = yesterday.toISOString().split('T')[0];
                    break;
                case 'this_week':
                    const firstDay = new Date(today);
                    firstDay.setDate(firstDay.getDate() - today.getDay());
                    startDate = firstDay.toISOString().split('T')[0];
                    endDate = new Date().toISOString().split('T')[0];
                    break;
                case 'last_7_days':
                    const sevenDaysAgo = new Date();
                    sevenDaysAgo.setDate(today.getDate() - 6);
                    startDate = sevenDaysAgo.toISOString().split('T')[0];
                    endDate = new Date().toISOString().split('T')[0];
                    break;
                case 'this_month':
                    startDate = new Date(today.getFullYear(), today.getMonth(), 1).toISOString().split('T')[0];
                    endDate = today.toISOString().split('T')[0];
                    break;
                case 'last_month':
                    const lastMonthStart = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                    const lastMonthEnd = new Date(today.getFullYear(), today.getMonth(), 0);
                    startDate = lastMonthStart.toISOString().split('T')[0];
                    endDate = lastMonthEnd.toISOString().split('T')[0];
                    break;
                case 'all_time':
                    startDate = '';
                    endDate = '';
                    break;
            }

            if (typeof startDate !== 'undefined' && typeof endDate !== 'undefined') {
                // Correctly target the form by its ID. The buttons are not inside the form,
                // so `closest()` will not work. We need a more robust selector.
                const form = document.getElementById('dashboard-filter-form') || this.closest('form');

                if (form) {
                    const rangeInput = form.querySelector('#range_filter');
                    const startDateInput = form.querySelector('#start_date_ad');
                    const endDateInput = form.querySelector('#end_date_ad');

                    if (startDateInput && endDateInput && rangeInput) {
                        startDateInput.value = startDate;
                        endDateInput.value = endDate;
                        rangeInput.value = range; // Set the active range
                        form.submit();
                    }
                }
            }
        });
    });

    // --- Prevent visible Nepali date field from being submitted ---
    document.querySelectorAll('form').forEach(form => {
        if (form.querySelector('.nepali-datepicker-input')) {
            form.addEventListener('submit', function() {
                form.querySelectorAll('.nepali-datepicker-input').forEach(input => input.disabled = true);
            });
        }
    });
});

// This single window.onload ensures all external scripts are loaded before our code runs.
window.onload = function() {
    // --- Initialize nepali.datepicker.v5 ---
    try {
        if (typeof NepaliFunctions === 'undefined') {
            console.error("NepaliFunctions library not loaded. Date picker will not work.");
            return;
        }
        document.querySelectorAll('.nepali-datepicker-input').forEach(function(input) {
            const hiddenInputId = input.getAttribute('data-hidden-input');
            const hiddenInput = document.getElementById(hiddenInputId);
            if (!hiddenInput) return;

            // On page load, set the visible Nepali date from the hidden English date
            if (hiddenInput.value) {
                input.value = NepaliFunctions.AD2BS(hiddenInput.value);
            }

            // Initialize the datepicker
            input.NepaliDatePicker({
                onSelect: function(selected) { // 'selected' is an object like { value: "2080-07-10", year: 2080, month: 7, day: 10 }
                    // We need to convert the selected BS date (year, month, day) to AD date.
                    const bsDateObject = {
                        year: selected.year,
                        month: selected.month,
                        day: selected.day
                    };
                    // Convert BS date object to AD date object
                    const adDateObject = NepaliFunctions.BS2AD(bsDateObject);
                    // Format the AD date object into 'YYYY-MM-DD' string, which is suitable for database storage.
                    if (hiddenInput) {
                        hiddenInput.value = NepaliFunctions.ConvertToDateFormat(adDateObject, 'YYYY-MM-DD');
                    }
                }
            });
        });
    } catch (e) {
        console.error("Error initializing Nepali Datepicker:", e);
    }
};
</script>
</body>
</html>
