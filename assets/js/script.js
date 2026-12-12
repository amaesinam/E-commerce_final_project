/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Live cart quantity stepper, real-time subtotal/total recalculation, and background AJAX session sync.
 * - SweetAlert2 confirmation dialogs, toast feedback, and URL query parameter filter initialization.
 *
 * Independently developed:
 * - Category and school-level product filtering workflow and AJAX add-to-cart interaction design.
 * - User confirmation requirements across cart, checkout, school fees, profile, and admin pages.
 */
(function () {
    "use strict";

    var SWAL_NAVY = "#142b52";
    var SWAL_GOLD = "#c9932c";
    var SWAL_DANGER = "#c0392b";
    var SWAL_CANCEL = "#64748b";

    function hasSwal() {
        return typeof window.Swal !== "undefined" && typeof window.Swal.fire === "function";
    }

    window.showStoreAlert = function (options) {
        var opts = options || {};
        var icon = opts.icon || "info";
        var title = opts.title || "";
        var text = opts.text || "";

        if (!hasSwal()) {
            if (text) {
                window.alert((title ? title + ": " : "") + text);
            }
            if (opts.redirectUrl) {
                window.location.href = opts.redirectUrl;
            }
            return Promise.resolve();
        }

        var swalConfig = {
            icon: icon,
            title: title,
            text: text,
            confirmButtonColor: SWAL_NAVY,
            confirmButtonText: opts.redirectUrl ? (opts.redirectLabel || "Continue") : "OK"
        };

        if (opts.redirectUrl) {
            swalConfig.showCancelButton = true;
            swalConfig.cancelButtonText = "Stay here";
            swalConfig.cancelButtonColor = SWAL_CANCEL;
        }

        return window.Swal.fire(swalConfig).then(function (result) {
            if (opts.redirectUrl && result.isConfirmed) {
                window.location.href = opts.redirectUrl;
            }
            return result;
        });
    };

    window.confirmStoreAction = function (options) {
        var opts = options || {};
        if (!hasSwal()) {
            return Promise.resolve(window.confirm(opts.text || opts.title || "Are you sure?"));
        }

        return window.Swal.fire({
            icon: opts.icon || "question",
            title: opts.title || "Please confirm",
            text: opts.text || "",
            showCancelButton: true,
            confirmButtonColor: opts.danger ? SWAL_DANGER : SWAL_NAVY,
            cancelButtonColor: SWAL_CANCEL,
            confirmButtonText: opts.confirmText || "Yes, continue",
            cancelButtonText: opts.cancelText || "Cancel",
            reverseButtons: true
        }).then(function (result) {
            return Boolean(result.isConfirmed);
        });
    };

    function showToast(icon, title) {
        if (!hasSwal()) {
            return;
        }
        window.Swal.fire({
            toast: true,
            position: "top-end",
            icon: icon,
            title: title,
            showConfirmButton: false,
            timer: 2600,
            timerProgressBar: true
        });
    }

    // Mobile navigation toggle
    document.addEventListener("DOMContentLoaded", function () {
        var toggle = document.querySelector(".nav-toggle");
        var collapse = document.querySelector(".header-collapse");
        if (toggle && collapse) {
            toggle.addEventListener("click", function () {
                var isOpen = collapse.classList.toggle("is-open");
                toggle.classList.toggle("is-open", isOpen);
                toggle.setAttribute("aria-expanded", isOpen ? "true" : "false");
            });
        }
    });

    // Logout confirmation with SweetAlert2
    document.addEventListener("click", function (event) {
        var logoutLink = event.target.closest(".js-confirm-logout");
        if (!logoutLink) {
            return;
        }
        event.preventDefault();
        window.confirmStoreAction({
            icon: "question",
            title: "Log out?",
            text: "Are you sure you want to log out of your account?",
            confirmText: "Yes, log out"
        }).then(function (confirmed) {
            if (confirmed) {
                window.location.href = logoutLink.getAttribute("href");
            }
        });
    });

    // Shop category, level, and search filtering
    var selectedCategory = "all";
    var selectedLevel = "all";
    var searchTerm = "";

    function updateFilterButtons() {
        document.querySelectorAll("[data-filter-category]").forEach(function (btn) {
            btn.classList.toggle("is-active", btn.getAttribute("data-filter-category") === selectedCategory);
        });
        document.querySelectorAll("[data-filter-level]").forEach(function (btn) {
            btn.classList.toggle("is-active", btn.getAttribute("data-filter-level") === selectedLevel);
        });
    }

    function applyFilters() {
        var products = document.querySelectorAll(".product-card");
        if (!products.length) {
            return;
        }

        var visibleCount = 0;
        var query = searchTerm.trim().toLowerCase();

        products.forEach(function (product) {
            var category = product.dataset.category || "";
            var level = product.dataset.level || "";
            var name = (product.dataset.name || "").toLowerCase();
            var description = (product.dataset.description || "").toLowerCase();

            var categoryMatch = selectedCategory === "all" || category === selectedCategory;
            var levelMatch = selectedLevel === "all" || level === selectedLevel;
            var searchMatch = query === "" || name.indexOf(query) !== -1 || description.indexOf(query) !== -1;

            var show = categoryMatch && levelMatch && searchMatch;
            product.style.display = show ? "" : "none";
            if (show) {
                visibleCount++;
            }
        });

        var countLabel = document.getElementById("shop-results-count");
        if (countLabel) {
            countLabel.textContent = "Showing " + visibleCount + " product" + (visibleCount === 1 ? "" : "s");
        }

        var emptyNotice = document.getElementById("no-filter-results");
        if (emptyNotice) {
            emptyNotice.style.display = visibleCount === 0 ? "block" : "none";
        }

        updateFilterButtons();
    }

    window.filterProducts = function (category) {
        selectedCategory = category || "all";
        applyFilters();
    };

    window.filterLevel = function (level) {
        selectedLevel = level || "all";
        applyFilters();
    };

    window.resetShopFilters = function () {
        selectedCategory = "all";
        selectedLevel = "all";
        searchTerm = "";
        var searchInput = document.getElementById("shop-search");
        if (searchInput) {
            searchInput.value = "";
        }
        applyFilters();
    };

    document.addEventListener("DOMContentLoaded", function () {
        var grid = document.querySelector(".products-grid");
        if (!grid) {
            return;
        }

        var params = new URLSearchParams(window.location.search);
        var urlCategory = params.get("category");
        var urlLevel = params.get("level");
        if (urlCategory) {
            selectedCategory = urlCategory;
        }
        if (urlLevel) {
            selectedLevel = urlLevel;
        }

        var searchInput = document.getElementById("shop-search");
        if (searchInput) {
            searchInput.addEventListener("input", function () {
                searchTerm = searchInput.value || "";
                applyFilters();
            });
        }

        applyFilters();
    });

    // AJAX Add to Cart with SweetAlert2 feedback
    document.addEventListener("submit", function (event) {
        var form = event.target.closest(".add-to-cart-form");
        if (!form) {
            return;
        }

        event.preventDefault();

        var qtyInput = form.querySelector('input[name="quantity"]');
        var qty = qtyInput ? parseInt(qtyInput.value, 10) : 1;
        if (!qty || qty < 1 || qty > 100000) {
            window.showStoreAlert({
                icon: "warning",
                title: "Invalid Quantity",
                text: "Please enter a valid quantity between 1 and 100,000."
            });
            return;
        }

        var button = form.querySelector('button[type="submit"]');
        var message = document.getElementById("cart-message");
        if (button) {
            button.disabled = true;
        }

        fetch(form.action, {
            method: "POST",
            body: new FormData(form),
            headers: {
                "Accept": "application/json",
                "X-Requested-With": "XMLHttpRequest"
            }
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok || !data.success) {
                        throw new Error(data.message || "Unable to add this product.");
                    }
                    return data;
                });
            })
            .then(function (data) {
                document.querySelectorAll("[data-cart-count]").forEach(function (counter) {
                    counter.textContent = data.cart_count;
                });
                if (message) {
                    message.textContent = data.message;
                    message.classList.add("is-visible");
                    message.classList.remove("is-error");
                }
                showToast("success", data.message || "Added to cart!");
            })
            .catch(function (error) {
                var errMsg = error.message || "Unable to add this product. Please try again.";
                if (message) {
                    message.textContent = errMsg;
                    message.classList.add("is-visible", "is-error");
                }
                window.showStoreAlert({
                    icon: "error",
                    title: "Could Not Add Item",
                    text: errMsg
                });
            })
            .finally(function () {
                if (button) {
                    button.disabled = false;
                }
            });
    });

    // Cart remove item confirmation (SweetAlert2)
    document.addEventListener("click", function (event) {
        var removeBtn = event.target.closest(".js-remove-cart-item");
        if (!removeBtn) {
            return;
        }
        event.preventDefault();
        var itemName = removeBtn.getAttribute("data-product-name") || "this product";
        var form = removeBtn.closest("form");
        if (!form) {
            return;
        }

        window.confirmStoreAction({
            icon: "warning",
            title: "Remove from cart?",
            text: "Remove \"" + itemName + "\" from your shopping cart?",
            confirmText: "Yes, remove",
            danger: true
        }).then(function (confirmed) {
            if (!confirmed) {
                return;
            }
            var hidden = document.createElement("input");
            hidden.type = "hidden";
            hidden.name = "remove_product";
            hidden.value = removeBtn.value;
            form.appendChild(hidden);
            form.submit();
        });
    });

    // Generic confirmed forms (Paystack checkout, School Fees, Profile, Admin actions)
    document.addEventListener("submit", function (event) {
        var form = event.target;

        // Cart update: confirm if any quantity is 0
        if (form.matches(".js-cart-form")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            var zeroFound = false;
            form.querySelectorAll('input[name^="quantities["]').forEach(function (inp) {
                if (parseInt(inp.value, 10) === 0) {
                    zeroFound = true;
                }
            });
            if (zeroFound) {
                event.preventDefault();
                window.confirmStoreAction({
                    icon: "warning",
                    title: "Remove zero-quantity items?",
                    text: "Items with quantity 0 will be removed from your cart. Continue?",
                    confirmText: "Yes, update cart",
                    danger: true
                }).then(function (ok) {
                    if (ok) {
                        form.dataset.swalConfirmed = "1";
                        var hidden = document.createElement("input");
                        hidden.type = "hidden";
                        hidden.name = "update_cart";
                        hidden.value = "1";
                        form.appendChild(hidden);
                        form.submit();
                    }
                });
            }
            return;
        }

        // School fee payment confirmation + validation
        if (form.matches(".js-confirm-school-fee")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            var student = (form.querySelector('[name="student_name"]') || {}).value || "";
            var level = (form.querySelector('[name="school_level"]') || {}).value || "";
            var amount = parseFloat((form.querySelector('[name="amount"]') || {}).value || "0");

            if (!student.trim() || !level || !amount || amount <= 0) {
                window.showStoreAlert({
                    icon: "warning",
                    title: "Incomplete Fee Details",
                    text: "Please enter the student's full name, choose a school level, and enter a valid positive amount."
                });
                return;
            }

            window.confirmStoreAction({
                icon: "info",
                title: "Confirm School Fee Payment",
                text: "Pay GH₵" + amount.toFixed(2) + " for " + student.trim() + " (" + level + ") via Paystack?",
                confirmText: "Proceed to Paystack"
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
            return;
        }

        // Shopping checkout confirmation
        if (form.matches(".js-confirm-paystack-order")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            var totalLabel = form.getAttribute("data-order-total") || "";
            window.confirmStoreAction({
                icon: "info",
                title: "Continue to Paystack?",
                text: totalLabel
                    ? "You will be redirected to Paystack to pay " + totalLabel + "."
                    : "You will be redirected to secure Paystack checkout.",
                confirmText: "Pay Now"
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
            return;
        }

        // Profile & password change validation + confirmation
        if (form.matches(".js-confirm-profile-save")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            window.confirmStoreAction({
                icon: "question",
                title: "Save profile changes?",
                text: "Update your personal details on your account?",
                confirmText: "Save Changes"
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
            return;
        }

        if (form.matches(".js-confirm-password-change")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            var newPass = (form.querySelector('[name="new_password"]') || {}).value || "";
            var confirmPass = (form.querySelector('[name="confirm_password"]') || {}).value || "";
            if (newPass.length < 8) {
                window.showStoreAlert({
                    icon: "warning",
                    title: "Password Too Short",
                    text: "Your new password must contain at least 8 characters."
                });
                return;
            }
            if (newPass !== confirmPass) {
                window.showStoreAlert({
                    icon: "error",
                    title: "Passwords Do Not Match",
                    text: "The new password and confirmation password do not match."
                });
                return;
            }
            window.confirmStoreAction({
                icon: "warning",
                title: "Change Password?",
                text: "Are you sure you want to change your account password?",
                confirmText: "Yes, change password"
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
            return;
        }

        // Admin product delete confirmation
        if (form.matches(".js-confirm-delete-product")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            var productName = form.getAttribute("data-product-name") || "this product";
            window.confirmStoreAction({
                icon: "warning",
                title: "Delete product?",
                text: "Delete \"" + productName + "\"? Products linked to existing orders cannot be deleted.",
                confirmText: "Yes, delete",
                danger: true
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
            return;
        }

        // Admin product save (validate <= 2MB image)
        if (form.matches(".js-product-form")) {
            var fileInput = form.querySelector('input[type="file"]');
            if (fileInput && fileInput.files && fileInput.files[0]) {
                if (fileInput.files[0].size > 2 * 1024 * 1024) {
                    event.preventDefault();
                    window.showStoreAlert({
                        icon: "warning",
                        title: "Image Too Large",
                        text: "Product images must be 2 MB or smaller."
                    });
                    return;
                }
            }
            return;
        }

        // Admin order status confirmation
        if (form.matches(".js-confirm-order-status")) {
            if (form.dataset.swalConfirmed === "1") {
                return;
            }
            event.preventDefault();
            var orderId = form.getAttribute("data-order-id") || "";
            var statusSelect = form.querySelector('select[name="status"]');
            var chosenStatus = statusSelect ? statusSelect.value : "";
            window.confirmStoreAction({
                icon: "question",
                title: "Update Order #" + orderId + "?",
                text: "Change order fulfilment status to \"" + chosenStatus + "\"?",
                confirmText: "Update Status"
            }).then(function (ok) {
                if (ok) {
                    form.dataset.swalConfirmed = "1";
                    form.submit();
                }
            });
        }
    });

    // Live cart unit stepper, instant subtotal/total calculation & session sync
    var activeCartSync = Promise.resolve();
    var cartSyncTimer = null;

    function formatMoney(amount) {
        return Number(amount || 0).toLocaleString("en-US", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function recalculateCartDom(cartForm) {
        var grandTotal = 0;
        var totalUnits = 0;
        cartForm.querySelectorAll("tr[data-cart-row]").forEach(function (row) {
            var pid = row.getAttribute("data-product-id");
            var unitPrice = parseFloat(row.getAttribute("data-unit-price") || "0");
            var input = row.querySelector(".js-cart-qty-input");
            var qty = input ? parseInt(input.value, 10) : 0;
            if (isNaN(qty) || qty < 0) {
                qty = 0;
            }
            if (qty > 100000) {
                qty = 100000;
                if (input) {
                    input.value = "100000";
                }
            }
            var subtotal = unitPrice * qty;
            grandTotal += subtotal;
            totalUnits += qty;
            var subEl = document.getElementById("cart-subtotal-" + pid);
            if (subEl) {
                subEl.textContent = formatMoney(subtotal);
            }
        });

        var grandEl = document.getElementById("cart-grand-total");
        if (grandEl) {
            grandEl.textContent = formatMoney(grandTotal);
        }
        document.querySelectorAll("[data-cart-count]").forEach(function (counter) {
            counter.textContent = String(totalUnits);
        });
    }

    function syncCartSession(cartForm) {
        var formData = new FormData(cartForm);
        formData.set("update_cart", "1");

        activeCartSync = fetch(cartForm.action, {
            method: "POST",
            body: formData,
            headers: {
                "Accept": "application/json",
                "X-Requested-With": "XMLHttpRequest"
            }
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    if (!response.ok || !data.success) {
                        throw new Error(data.message || "Unable to update cart.");
                    }
                    return data;
                });
            })
            .then(function (data) {
                document.querySelectorAll("[data-cart-count]").forEach(function (counter) {
                    counter.textContent = data.cart_count;
                });
                var grandEl = document.getElementById("cart-grand-total");
                if (grandEl && data.total_formatted) {
                    grandEl.textContent = data.total_formatted;
                }
                if (data.subtotals) {
                    Object.keys(data.subtotals).forEach(function (pid) {
                        var subEl = document.getElementById("cart-subtotal-" + pid);
                        if (subEl) {
                            subEl.textContent = data.subtotals[pid];
                        }
                    });
                }
                if (data.empty) {
                    window.location.reload();
                }
            })
            .catch(function () {
                // Keep manual Update Cart button working if network fails
            });

        return activeCartSync;
    }

    document.addEventListener("click", function (event) {
        var minusBtn = event.target.closest(".js-qty-minus");
        var plusBtn = event.target.closest(".js-qty-plus");
        if (!minusBtn && !plusBtn) {
            return;
        }
        var row = event.target.closest("tr[data-cart-row]");
        var cartForm = event.target.closest(".js-cart-form");
        var input = row ? row.querySelector(".js-cart-qty-input") : null;
        if (!row || !cartForm || !input) {
            return;
        }

        var current = parseInt(input.value, 10);
        if (isNaN(current) || current < 0) {
            current = 0;
        }
        var next = plusBtn ? Math.min(100000, current + 1) : Math.max(0, current - 1);

        if (next === 0) {
            var itemName = (row.querySelector(".js-remove-cart-item") || {}).getAttribute("data-product-name") || "this item";
            window.confirmStoreAction({
                icon: "warning",
                title: "Remove item?",
                text: "Setting quantity to 0 will remove \"" + itemName + "\" from your cart.",
                confirmText: "Yes, remove",
                danger: true
            }).then(function (confirmed) {
                if (confirmed) {
                    input.value = "0";
                    recalculateCartDom(cartForm);
                    syncCartSession(cartForm).then(function () {
                        row.remove();
                    });
                }
            });
            return;
        }

        input.value = String(next);
        recalculateCartDom(cartForm);
        clearTimeout(cartSyncTimer);
        cartSyncTimer = setTimeout(function () {
            syncCartSession(cartForm);
        }, 180);
    });

    document.addEventListener("input", function (event) {
        if (!event.target.matches(".js-cart-qty-input")) {
            return;
        }
        var cartForm = event.target.closest(".js-cart-form");
        if (!cartForm) {
            return;
        }
        recalculateCartDom(cartForm);
        clearTimeout(cartSyncTimer);
        cartSyncTimer = setTimeout(function () {
            syncCartSession(cartForm);
        }, 350);
    });

    document.addEventListener("click", function (event) {
        var checkoutLink = event.target.closest(".js-proceed-checkout");
        if (!checkoutLink) {
            return;
        }
        var cartForm = document.querySelector(".js-cart-form");
        if (!cartForm) {
            return;
        }
        event.preventDefault();
        clearTimeout(cartSyncTimer);
        syncCartSession(cartForm).then(function () {
            window.location.href = checkoutLink.getAttribute("href");
        });
    });

    // Sales report custom range toggle
    document.addEventListener("DOMContentLoaded", function () {
        var periodSelect = document.getElementById("period");
        var customRange = document.getElementById("custom-range");
        if (periodSelect && customRange) {
            periodSelect.addEventListener("change", function () {
                customRange.classList.toggle("visible", periodSelect.value === "custom");
            });
        }
    });
})();
