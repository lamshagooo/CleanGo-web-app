// Pages that need a logged-in user with one of these roles.
const protectedPages = {
    "booking": ["customer"],
    "my-bookings": ["customer"],
    "cleaner-dashboard": ["cleaner"],
    "admin-dashboard": ["admin"]
};


// Load HTML pages without reloading the whole website
async function loadView() {
    const app = document.getElementById("app");

    const hash = window.location.hash.substring(1) || "home";
    const parts = hash.split("?");

    const viewName = parts[0];
    const params = new URLSearchParams(parts[1] || "");

    // Role-based access in the browser. The API checks the same rules again.
    const allowedRoles = protectedPages[viewName];
    const user = getUser();

    if (allowedRoles && !user) {
        sessionStorage.setItem("cleango_message", "Please log in to open this page.");
        sessionStorage.setItem("cleango_after_login", window.location.hash);
        window.location.hash = "#login";
        return;
    }

    if (allowedRoles && !allowedRoles.includes(user.role)) {
        app.innerHTML = `
            <section class="container py-5">
                <div class="alert alert-warning">
                    Access denied: this page is only for ${allowedRoles.join(", ")} accounts.
                </div>
            </section>`;
        return;
    }

    try {
        const response = await fetch(`views/${viewName}.html`);

        if (!response.ok) {
            app.innerHTML = "<p>Page could not be loaded.</p>";
            return;
        }

        app.innerHTML = await response.text();

        if (viewName === "login") initializeLogin();
        if (viewName === "register") initializeRegister();
        if (viewName === "cleaners") loadCleaners();
        if (viewName === "cleaner-profile") loadCleanerProfile(params.get("cleaner"));
        if (viewName === "booking") initializeBooking(params.get("cleaner"));
        if (viewName === "my-bookings") loadMyBookings();
        if (viewName === "cleaner-dashboard") loadCleanerDashboard();
        if (viewName === "admin-dashboard") loadAdminDashboard();

    } catch (error) {
        app.innerHTML = "<p>Something went wrong.</p>";
        console.error(error);
    }
}


// Show only the links that fit the logged-in user's role
function updateNavigation() {
    const user = getUser();

    document.querySelectorAll("[data-role]").forEach(link => {
        link.style.display = user && user.role === link.dataset.role ? "" : "none";
    });

    document.getElementById("nav-login").style.display = user ? "none" : "";
    document.getElementById("nav-logout").style.display = user ? "" : "none";
    document.getElementById("nav-user-name").textContent = user ? `Hi, ${user.name}` : "";
}


// ======================= LOGIN AND REGISTRATION =======================

function initializeLogin() {
    const message = sessionStorage.getItem("cleango_message");
    if (message) {
        showMessage("login-message", message, "warning");
        sessionStorage.removeItem("cleango_message");
    }

    document.getElementById("login-form").addEventListener("submit", async function(event) {
        event.preventDefault();

        try {
            const result = await apiRequest("POST", "/auth/login", {
                email: document.getElementById("login-email").value,
                password: document.getElementById("login-password").value
            });
            finishLogin(result);
        } catch (error) {
            showMessage("login-message", error.message);
        }
    });
}

function initializeRegister() {
    document.getElementById("register-form").addEventListener("submit", async function(event) {
        event.preventDefault();

        const firstName = document.getElementById("first-name").value.trim();
        const lastName = document.getElementById("last-name").value.trim();

        try {
            const result = await apiRequest("POST", "/auth/register", {
                name: `${firstName} ${lastName}`,
                email: document.getElementById("register-email").value,
                password: document.getElementById("register-password").value,
                role: document.getElementById("register-role").value
            });
            finishLogin(result);
        } catch (error) {
            showMessage("register-message", error.message);
        }
    });
}

// Save the token and open the right page for the user's role
function finishLogin(result) {
    saveLogin(result.token, result.user);
    updateNavigation();

    const startPages = {
        customer: "#cleaners",
        cleaner: "#cleaner-dashboard",
        admin: "#admin-dashboard"
    };
    const nextPage = sessionStorage.getItem("cleango_after_login") || startPages[result.user.role];
    sessionStorage.removeItem("cleango_after_login");
    window.location.hash = nextPage;
}


// ======================= CLEANERS (public) =======================

// Returns a text like "Standard Cleaning, Deep Cleaning" for one cleaner
function serviceNames(cleanerId, pairs, services) {
    const names = pairs
        .filter(pair => Number(pair.cleaner_id) === Number(cleanerId))
        .map(pair => services.find(service => Number(service.id) === Number(pair.service_id)))
        .filter(service => service)
        .map(service => service.name);

    return names.length ? names.join(", ") : "No services yet";
}

function ratingText(cleaner) {
    return cleaner.rating ? `⭐ ${cleaner.rating}` : "⭐ New";
}

async function loadCleaners() {
    const list = document.getElementById("cleaner-list");

    try {
        const [cleaners, pairs, services] = await Promise.all([
            apiRequest("GET", "/cleaner-profiles"),
            apiRequest("GET", "/cleaner-services"),
            apiRequest("GET", "/services")
        ]);

        if (cleaners.length === 0) {
            list.innerHTML = `<p class="text-muted">No cleaners yet.</p>`;
            return;
        }

        list.innerHTML = cleaners.map(cleaner => `
            <div class="col-md-6 col-lg-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="card-title">${escapeHtml(cleaner.name)}</h5>
                        <p class="card-text">${escapeHtml(serviceNames(cleaner.id, pairs, services))}</p>
                        <p>${ratingText(cleaner)} | ${Number(cleaner.hourly_rate)} KM/hour</p>

                        <a href="#cleaner-profile?cleaner=${cleaner.id}"
                           class="btn btn-success">
                            View Profile
                        </a>

                        <a href="#booking?cleaner=${cleaner.id}"
                           class="btn btn-success">
                            Book Now
                        </a>
                    </div>
                </div>
            </div>`).join("");

    } catch (error) {
        list.innerHTML = `<div class="alert alert-danger">${escapeHtml(error.message)}</div>`;
    }
}

async function loadCleanerProfile(cleanerId) {
    try {
        const [cleaner, pairs, services, reviews] = await Promise.all([
            apiRequest("GET", `/cleaner-profiles/${cleanerId}`),
            apiRequest("GET", "/cleaner-services"),
            apiRequest("GET", "/services"),
            apiRequest("GET", `/cleaner-profiles/${cleanerId}/reviews`)
        ]);

        const offered = serviceNames(cleaner.id, pairs, services);
        const price = Number(cleaner.hourly_rate);

        document.getElementById("profile-avatar").textContent = initials(cleaner.name);
        document.getElementById("profile-name").textContent = cleaner.name;
        document.getElementById("profile-service").textContent =
            `${cleaner.experience_years} years of experience · ${cleaner.location || "Location not set"}`;
        document.getElementById("profile-rating").textContent =
            `${ratingText(cleaner)} (${cleaner.review_count} reviews) | ${price} KM/hour`;
        document.getElementById("profile-about").textContent = cleaner.bio || "No description yet.";
        document.getElementById("profile-services").textContent = offered;
        document.getElementById("profile-price").textContent = `${price} KM/hour`;
        document.getElementById("profile-book-button").href = `#booking?cleaner=${cleaner.id}`;

        if (reviews.length > 0) {
            document.getElementById("profile-reviews").innerHTML = reviews.map(review => `
                <div class="border-bottom py-2">
                    <strong>${"⭐".repeat(review.rating)}</strong>
                    <span class="text-muted small">
                        ${escapeHtml(review.customer_name)} · ${escapeHtml(review.service_name)}
                    </span>
                    <p class="mb-0">${escapeHtml(review.comment || "")}</p>
                </div>`).join("");
        }

    } catch (error) {
        showMessage("profile-message", error.message);
    }
}


// ======================= BOOKING (customer) =======================

async function initializeBooking(cleanerId) {
    const form = document.getElementById("booking-form");
    const serviceSelect = document.getElementById("cleaning-service");
    const duration = document.getElementById("booking-duration");
    const estimate = document.getElementById("booking-estimate");
    const dateInput = document.getElementById("booking-date");
    const timeInput = document.getElementById("booking-time");
    let cleaner;

    try {
        const [profile, pairs, services] = await Promise.all([
            apiRequest("GET", `/cleaner-profiles/${cleanerId}`),
            apiRequest("GET", "/cleaner-services"),
            apiRequest("GET", "/services")
        ]);
        cleaner = profile;

        // Only show the services this cleaner offers
        pairs
            .filter(pair => Number(pair.cleaner_id) === Number(cleaner.id))
            .forEach(pair => {
                const service = services.find(item => Number(item.id) === Number(pair.service_id));
                if (service) {
                    serviceSelect.innerHTML += `<option value="${service.id}">${escapeHtml(service.name)}</option>`;
                }
            });

    } catch (error) {
        showMessage("booking-message", error.message);
        return;
    }

    const price = Number(cleaner.hourly_rate);
    document.getElementById("cleaner-name").value = cleaner.name;
    document.getElementById("booking-rate").textContent =
        `${cleaner.name}'s rate is ${price} KM per hour.`;

    // Update price based on selected cleaner and duration
    function updateEstimate() {
        estimate.textContent = `${Number(duration.value) * price} KM`;
    }

    duration.addEventListener("change", updateEstimate);
    updateEstimate();

    // Prevent booking in the past
    function getToday() {
        const today = new Date();
        const year = today.getFullYear();
        const month = String(today.getMonth() + 1).padStart(2, "0");
        const day = String(today.getDate()).padStart(2, "0");

        return `${year}-${month}-${day}`;
    }

    dateInput.min = getToday();

    function validateDateTime() {
        dateInput.min = getToday();

        if (!dateInput.value || !timeInput.value) {
            timeInput.setCustomValidity("");
            return;
        }

        const selected = new Date(`${dateInput.value}T${timeInput.value}`);

        if (selected <= new Date()) {
            timeInput.setCustomValidity("Please choose a future date and time.");
        } else {
            timeInput.setCustomValidity("");
        }
    }

    dateInput.addEventListener("change", validateDateTime);
    timeInput.addEventListener("change", validateDateTime);

    initializeAddressSearch();

    form.addEventListener("submit", async function(event) {
        event.preventDefault();
        validateDateTime();

        if (!timeInput.reportValidity()) {
            return;
        }

        const address = document.getElementById("booking-address").value.trim();
        if (!address) {
            showMessage("booking-message", "Please search and choose an address, or type it.", "warning");
            return;
        }

        try {
            await apiRequest("POST", "/bookings", {
                cleaner_id: Number(cleaner.id),
                service_id: Number(serviceSelect.value),
                booking_date: dateInput.value,
                booking_time: timeInput.value,
                duration: Number(duration.value),
                address: address
            });
            showMessage("booking-message", "Booking created! Redirecting to My Bookings...", "success");
            setTimeout(() => window.location.hash = "#my-bookings", 1000);
        } catch (error) {
            showMessage("booking-message", error.message);
        }
    });
}

// External API: search the address with Nominatim (through our backend)
function initializeAddressSearch() {
    const searchInput = document.getElementById("address-search");
    const results = document.getElementById("address-results");
    const chosenAddress = document.getElementById("booking-address");

    document.getElementById("address-search-button").addEventListener("click", async function() {
        results.innerHTML = `<span class="text-muted small">Searching...</span>`;

        try {
            const data = await apiRequest("GET",
                "/locations/search?address=" + encodeURIComponent(searchInput.value));

            if (data.matches.length === 0) {
                results.innerHTML = `<span class="text-muted small">No address found.</span>`;
                return;
            }

            results.innerHTML = data.matches.map(match => `
                <button type="button" class="list-group-item list-group-item-action small"
                        data-address="${escapeHtml(match.address)}">
                    ${escapeHtml(match.address)}
                </button>`).join("");

            results.querySelectorAll("button").forEach(button => {
                button.addEventListener("click", function() {
                    chosenAddress.value = button.dataset.address;
                    results.innerHTML = "";
                });
            });

        } catch (error) {
            // The booking still works: the customer can type the address.
            results.innerHTML = `<span class="text-danger small">${escapeHtml(error.message)}
                You can type the address in the field below.</span>`;
        }
    });
}


// ======================= MY BOOKINGS (customer) =======================

async function loadMyBookings() {
    const list = document.getElementById("my-bookings-list");

    try {
        const bookings = await apiRequest("GET", "/bookings");

        if (bookings.length === 0) {
            list.innerHTML = `<p class="text-muted">You have no bookings yet.
                <a href="#cleaners">Find a cleaner</a>.</p>`;
            return;
        }

        list.innerHTML = bookings.map(booking => `
            <div class="col-12">
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <div class="d-flex justify-content-between
                                    align-items-center flex-wrap gap-2">
                            <h2 class="h5 mb-0">${escapeHtml(booking.service_name)}</h2>
                            ${statusBadge(booking.status)}
                        </div>

                        <p class="text-muted mt-3 mb-2">Cleaner: ${escapeHtml(booking.cleaner_name)}</p>
                        <p class="mb-2">Date: ${formatDate(booking.booking_date)}</p>
                        <p class="mb-2">Time: ${booking.booking_time.substring(0, 5)}</p>
                        <p class="mb-2">Duration: ${booking.duration} hours</p>
                        <p class="mb-2">Address: ${escapeHtml(booking.address || "Not set")}</p>
                        <p class="fw-bold mb-0">Total: ${booking.duration * Number(booking.hourly_rate)} KM</p>

                        ${bookingActions(booking)}
                    </div>
                </div>
            </div>`).join("");

    } catch (error) {
        list.innerHTML = `<div class="alert alert-danger">${escapeHtml(error.message)}</div>`;
    }
}

// Cancel button for open bookings, review form for completed bookings
function bookingActions(booking) {
    if (booking.status === "pending" || booking.status === "confirmed") {
        return `<button class="btn btn-outline-danger btn-sm mt-3"
                        onclick="cancelBooking(${booking.id})">Cancel Booking</button>`;
    }

    if (booking.status === "completed" && !booking.review_id) {
        return `
            <form class="row g-2 mt-3" onsubmit="submitReview(event, ${booking.id})">
                <div class="col-md-3">
                    <select class="form-select" id="rating-${booking.id}">
                        <option value="5">⭐⭐⭐⭐⭐</option>
                        <option value="4">⭐⭐⭐⭐</option>
                        <option value="3">⭐⭐⭐</option>
                        <option value="2">⭐⭐</option>
                        <option value="1">⭐</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <input type="text" class="form-control" id="comment-${booking.id}"
                           placeholder="Write a short review">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-success w-100">Leave Review</button>
                </div>
            </form>`;
    }

    if (booking.review_id) {
        return `<p class="text-muted small mt-3 mb-0">Thank you for your review!</p>`;
    }

    return "";
}

async function cancelBooking(id) {
    if (!confirm("Cancel this booking?")) {
        return;
    }
    try {
        await apiRequest("PATCH", `/bookings/${id}`, { status: "cancelled" });
        loadMyBookings();
    } catch (error) {
        showMessage("bookings-message", error.message);
    }
}

async function submitReview(event, bookingId) {
    event.preventDefault();
    try {
        await apiRequest("POST", "/reviews", {
            booking_id: bookingId,
            rating: Number(document.getElementById(`rating-${bookingId}`).value),
            comment: document.getElementById(`comment-${bookingId}`).value
        });
        loadMyBookings();
    } catch (error) {
        showMessage("bookings-message", error.message);
    }
}


// ======================= CLEANER DASHBOARD =======================

async function loadCleanerDashboard() {
    const user = getUser();
    document.getElementById("cleaner-welcome").textContent =
        `Welcome back, ${user.name}! Manage your cleaning appointments.`;

    try {
        const [bookings, profiles] = await Promise.all([
            apiRequest("GET", "/bookings"),
            apiRequest("GET", "/cleaner-profiles")
        ]);

        // Statistics
        document.getElementById("stat-total").textContent = bookings.length;
        document.getElementById("stat-upcoming").textContent =
            bookings.filter(booking => booking.status === "pending" || booking.status === "confirmed").length;
        document.getElementById("stat-completed").textContent =
            bookings.filter(booking => booking.status === "completed").length;

        // Appointments
        const table = document.getElementById("cleaner-bookings");
        table.innerHTML = bookings.length === 0
            ? `<tr><td colspan="7" class="text-muted">No appointments yet.</td></tr>`
            : bookings.map(booking => `
                <tr>
                    <td>${escapeHtml(booking.customer_name)}</td>
                    <td>${escapeHtml(booking.service_name)}</td>
                    <td>${formatDate(booking.booking_date)}</td>
                    <td>${booking.booking_time.substring(0, 5)}</td>
                    <td class="small">${escapeHtml(booking.address || "-")}</td>
                    <td>${statusBadge(booking.status)}</td>
                    <td>${cleanerActions(booking)}</td>
                </tr>`).join("");

        // Profile form
        const profile = profiles.find(item => Number(item.user_id) === Number(user.id));
        fillCleanerProfileForm(profile);

    } catch (error) {
        showMessage("cleaner-message", error.message);
    }
}

function cleanerActions(booking) {
    let buttons = "";
    if (booking.status === "pending") {
        buttons += `<button class="btn btn-success btn-sm me-1"
                    onclick="changeBookingStatus(${booking.id}, 'confirmed')">Confirm</button>`;
    }
    if (booking.status === "confirmed") {
        buttons += `<button class="btn btn-success btn-sm me-1"
                    onclick="changeBookingStatus(${booking.id}, 'completed')">Complete</button>`;
    }
    if (booking.status === "pending" || booking.status === "confirmed") {
        buttons += `<button class="btn btn-outline-danger btn-sm"
                    onclick="changeBookingStatus(${booking.id}, 'cancelled')">Cancel</button>`;
    }
    return buttons;
}

async function changeBookingStatus(id, status) {
    try {
        await apiRequest("PATCH", `/bookings/${id}`, { status: status });
        loadCleanerDashboard();
    } catch (error) {
        showMessage("cleaner-message", error.message);
    }
}

function fillCleanerProfileForm(profile) {
    if (profile) {
        document.getElementById("profile-rate").value = Number(profile.hourly_rate);
        document.getElementById("profile-location").value = profile.location || "";
        document.getElementById("profile-experience").value = profile.experience_years;
        document.getElementById("profile-bio").value = profile.bio || "";

        const viewLink = document.getElementById("view-my-profile");
        viewLink.href = `#cleaner-profile?cleaner=${profile.id}`;
        viewLink.classList.remove("d-none");

        loadCleanerServices(profile.id);
    }

    document.getElementById("cleaner-profile-form").onsubmit = async function(event) {
        event.preventDefault();

        const data = {
            hourly_rate: Number(document.getElementById("profile-rate").value),
            location: document.getElementById("profile-location").value,
            experience_years: Number(document.getElementById("profile-experience").value || 0),
            bio: document.getElementById("profile-bio").value
        };

        try {
            // First save creates the profile, later saves update it.
            if (profile) {
                await apiRequest("PATCH", `/cleaner-profiles/${profile.id}`, data);
            } else {
                await apiRequest("POST", "/cleaner-profiles", data);
            }
            showMessage("cleaner-message", "Profile saved.", "success");
            loadCleanerDashboard();
        } catch (error) {
            showMessage("cleaner-message", error.message);
        }
    };
}

// Checkbox list: checked = this cleaner offers the service
async function loadCleanerServices(cleanerId) {
    const container = document.getElementById("cleaner-services-list");
    const [services, pairs] = await Promise.all([
        apiRequest("GET", "/services"),
        apiRequest("GET", "/cleaner-services")
    ]);

    container.innerHTML = services.map(service => {
        const offered = pairs.some(pair =>
            Number(pair.cleaner_id) === Number(cleanerId) && Number(pair.service_id) === Number(service.id));
        return `
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="offer-${service.id}"
                       ${offered ? "checked" : ""}
                       onchange="toggleService(${cleanerId}, ${service.id}, this.checked)">
                <label class="form-check-label" for="offer-${service.id}">
                    ${escapeHtml(service.name)} (from ${Number(service.base_price)} KM)
                </label>
            </div>`;
    }).join("");
}

async function toggleService(cleanerId, serviceId, offered) {
    try {
        if (offered) {
            await apiRequest("POST", "/cleaner-services", { cleaner_id: cleanerId, service_id: serviceId });
        } else {
            await apiRequest("DELETE", `/cleaner-services/${cleanerId}/${serviceId}`);
        }
        showMessage("cleaner-message", "Services updated.", "success");
    } catch (error) {
        showMessage("cleaner-message", error.message);
        loadCleanerServices(cleanerId);
    }
}


// ======================= ADMIN DASHBOARD =======================

async function loadAdminDashboard() {
    try {
        const [users, cleaners, services, pairs, bookings, reviews] = await Promise.all([
            apiRequest("GET", "/users"),
            apiRequest("GET", "/cleaner-profiles"),
            apiRequest("GET", "/services"),
            apiRequest("GET", "/cleaner-services"),
            apiRequest("GET", "/bookings"),
            apiRequest("GET", "/reviews")
        ]);

        document.getElementById("stat-users").textContent = users.length;
        document.getElementById("stat-cleaners").textContent = cleaners.length;
        document.getElementById("stat-bookings").textContent = bookings.length;

        document.getElementById("admin-users").innerHTML = users.map(user => `
            <tr>
                <td>${escapeHtml(user.name)}</td>
                <td>${escapeHtml(user.email)}</td>
                <td>
                    <select class="form-select form-select-sm"
                            onchange="adminUpdate('/users/${user.id}', { role: this.value })">
                        ${["customer", "cleaner", "admin"].map(role =>
                            `<option ${role === user.role ? "selected" : ""}>${role}</option>`).join("")}
                    </select>
                </td>
                <td>${deleteButton(`/users/${user.id}`)}</td>
            </tr>`).join("");

        document.getElementById("admin-cleaners").innerHTML = cleaners.map(cleaner => `
            <tr>
                <td>${escapeHtml(cleaner.name)}</td>
                <td>${escapeHtml(cleaner.location || "-")}</td>
                <td>
                    <input type="number" class="form-control form-control-sm" style="max-width: 110px"
                           min="0" step="0.5" value="${Number(cleaner.hourly_rate)}"
                           onchange="adminUpdate('/cleaner-profiles/${cleaner.id}', { hourly_rate: Number(this.value) })">
                </td>
                <td>${ratingText(cleaner)}</td>
                <td>${deleteButton(`/cleaner-profiles/${cleaner.id}`)}</td>
            </tr>`).join("");

        document.getElementById("admin-services").innerHTML = services.map(service => `
            <tr>
                <td>${escapeHtml(service.name)}</td>
                <td>${escapeHtml(service.description || "")}</td>
                <td>
                    <input type="number" class="form-control form-control-sm" style="max-width: 110px"
                           min="0" step="0.5" value="${Number(service.base_price)}"
                           onchange="adminUpdate('/services/${service.id}', { base_price: Number(this.value) })">
                </td>
                <td>${deleteButton(`/services/${service.id}`)}</td>
            </tr>`).join("");

        const cleanerName = id => (cleaners.find(c => Number(c.id) === Number(id)) || {}).name || `#${id}`;

        document.getElementById("admin-pairs").innerHTML = pairs.map(pair => `
            <tr>
                <td>${escapeHtml(cleanerName(pair.cleaner_id))}</td>
                <td>
                    <select class="form-select form-select-sm"
                            onchange="adminUpdate('/cleaner-services/${pair.cleaner_id}/${pair.service_id}', { service_id: Number(this.value) })">
                        ${services.map(service => `<option value="${service.id}"
                            ${Number(service.id) === Number(pair.service_id) ? "selected" : ""}>${escapeHtml(service.name)}</option>`).join("")}
                    </select>
                </td>
                <td>${deleteButton(`/cleaner-services/${pair.cleaner_id}/${pair.service_id}`)}</td>
            </tr>`).join("");

        document.getElementById("pair-cleaner").innerHTML = cleaners.map(cleaner =>
            `<option value="${cleaner.id}">${escapeHtml(cleaner.name)}</option>`).join("");
        document.getElementById("pair-service").innerHTML = services.map(service =>
            `<option value="${service.id}">${escapeHtml(service.name)}</option>`).join("");

        const statuses = ["pending", "confirmed", "completed", "cancelled"];
        document.getElementById("admin-bookings").innerHTML = bookings.map(booking => `
            <tr>
                <td>${escapeHtml(booking.customer_name)}</td>
                <td>${escapeHtml(booking.cleaner_name)}</td>
                <td>${escapeHtml(booking.service_name)}</td>
                <td>${formatDate(booking.booking_date)}</td>
                <td>
                    <select class="form-select form-select-sm"
                            onchange="adminUpdate('/bookings/${booking.id}', { status: this.value })">
                        ${statuses.map(status =>
                            `<option ${status === booking.status ? "selected" : ""}>${status}</option>`).join("")}
                    </select>
                </td>
                <td>${deleteButton(`/bookings/${booking.id}`)}</td>
            </tr>`).join("");

        document.getElementById("admin-reviews").innerHTML = reviews.map(review => `
            <tr>
                <td>#${review.booking_id}</td>
                <td>
                    <select class="form-select form-select-sm"
                            onchange="adminUpdate('/reviews/${review.id}', { rating: Number(this.value) })">
                        ${[5, 4, 3, 2, 1].map(rating =>
                            `<option ${rating === Number(review.rating) ? "selected" : ""}>${rating}</option>`).join("")}
                    </select>
                </td>
                <td>${escapeHtml(review.comment || "")}</td>
                <td>${deleteButton(`/reviews/${review.id}`)}</td>
            </tr>`).join("");

    } catch (error) {
        showMessage("admin-message", error.message);
    }

    document.getElementById("admin-service-form").onsubmit = async function(event) {
        event.preventDefault();
        await adminSave("POST", "/services", {
            name: document.getElementById("service-name").value,
            base_price: Number(document.getElementById("service-price").value),
            description: document.getElementById("service-description").value
        });
        event.target.reset();
    };

    document.getElementById("admin-pair-form").onsubmit = async function(event) {
        event.preventDefault();
        await adminSave("POST", "/cleaner-services", {
            cleaner_id: Number(document.getElementById("pair-cleaner").value),
            service_id: Number(document.getElementById("pair-service").value)
        });
    };
}

function deleteButton(path) {
    return `<button class="btn btn-outline-danger btn-sm"
                    onclick="adminDelete('${path}')">Delete</button>`;
}

// Runs one admin request, shows the result and reloads the tables
async function adminSave(method, path, data = null) {
    try {
        await apiRequest(method, path, data);
        await loadAdminDashboard();
        showMessage("admin-message", "Saved.", "success");
    } catch (error) {
        showMessage("admin-message", error.message);
    }
}

function adminUpdate(path, data) {
    adminSave("PATCH", path, data);
}

function adminDelete(path) {
    if (confirm("Delete this record?")) {
        adminSave("DELETE", path);
    }
}


// ======================= START =======================

document.getElementById("nav-logout").addEventListener("click", function() {
    logout();
    updateNavigation();
});

// SPA navigation
window.addEventListener("hashchange", loadView);
updateNavigation();
loadView();
