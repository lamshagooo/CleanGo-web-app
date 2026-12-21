// Address of the backend API (see README: php -S 127.0.0.1:8083 ...).
const API_URL = "http://127.0.0.1:8083";


// ---------- Logged-in user (saved in the browser) ----------

function saveLogin(token, user) {
    localStorage.setItem("cleango_token", token);
    localStorage.setItem("cleango_user", JSON.stringify(user));
}

function getToken() {
    return localStorage.getItem("cleango_token");
}

function getUser() {
    const user = localStorage.getItem("cleango_user");
    return user ? JSON.parse(user) : null;
}

function logout() {
    localStorage.removeItem("cleango_token");
    localStorage.removeItem("cleango_user");
}


// ---------- AJAX helper used by every page ----------

// Sends a request to the API and returns the JSON answer.
// The JWT token is added automatically when the user is logged in.
async function apiRequest(method, path, data = null) {
    const headers = {};
    const token = getToken();

    if (token) {
        headers["Authorization"] = "Bearer " + token;
    }

    const options = { method: method, headers: headers };

    if (data !== null) {
        headers["Content-Type"] = "application/json";
        options.body = JSON.stringify(data);
    }

    const response = await fetch(API_URL + path, options);

    // 401: no token, wrong token or expired token -> log in again.
    if (response.status === 401 && path !== "/auth/login") {
        logout();
        updateNavigation();
        sessionStorage.setItem("cleango_message", "Your session has ended. Please log in again.");
        window.location.hash = "#login";
        throw new Error("Please log in to continue.");
    }

    // 204 No Content (for example after DELETE) has no JSON body.
    if (response.status === 204) {
        return null;
    }

    const result = await response.json();

    // 403: logged in, but not allowed. Other errors: show the API message.
    if (!response.ok) {
        if (response.status === 403) {
            throw new Error("Access denied: " + result.error);
        }
        throw new Error(result.error || "Request failed.");
    }

    return result;
}


// ---------- Small helpers ----------

// Makes text from the API safe before it is put into HTML (prevents XSS).
// Quotes are replaced too, because some values go into HTML attributes.
function escapeHtml(value) {
    return String(value ?? "")
        .replaceAll("&", "&amp;")
        .replaceAll("<", "&lt;")
        .replaceAll(">", "&gt;")
        .replaceAll('"', "&quot;")
        .replaceAll("'", "&#39;");
}

function showMessage(elementId, text, type = "danger") {
    const element = document.getElementById(elementId);
    if (element) {
        element.className = `alert alert-${type} mt-3`;
        element.textContent = text;
    }
}

function formatDate(date) {
    return new Date(date + "T00:00:00").toLocaleDateString("en-US", {
        year: "numeric", month: "long", day: "numeric"
    });
}

function initials(name) {
    return name.split(" ").map(part => part[0]).join("").substring(0, 2).toUpperCase();
}

function statusBadge(status) {
    const colors = {
        pending: "bg-warning text-dark",
        confirmed: "bg-success",
        completed: "bg-secondary",
        cancelled: "bg-danger"
    };
    const label = status.charAt(0).toUpperCase() + status.slice(1);
    return `<span class="badge ${colors[status] || "bg-light"}">${label}</span>`;
}
