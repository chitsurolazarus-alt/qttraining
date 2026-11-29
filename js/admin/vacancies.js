import { supabase } from "../supabase-client.js";
import { requireAuth, attachLogout, attachSidebarToggle, showAdminEmail } from "./auth-guard.js";
import { emailSubscribers, showNotice } from "./notify.js";

attachLogout("[data-logout-btn]");
attachSidebarToggle();

const TABLE = "vacancies";
const tbody = document.querySelector("[data-table-body]");
const form = document.querySelector("[data-form-panel]");
const addBtn = document.querySelector("[data-add-btn]");
const cancelBtn = document.querySelector("[data-cancel-btn]");
const status = document.querySelector("[data-form-status]");
const emailNote = document.querySelector("[data-email-note]");
let editingEmailedAt = null;

function escapeHtml(str) {
  const div = document.createElement("div");
  div.textContent = str == null ? "" : String(str);
  return div.innerHTML;
}

function formatDate(iso) {
  if (!iso) return "No closing date";
  return new Date(iso).toLocaleDateString("en-ZA", { year: "numeric", month: "short", day: "numeric" });
}

function today() { return new Date().toISOString().slice(0, 10); }

function setEmailState(emailedAt) {
  editingEmailedAt = emailedAt || null;
  form.email_subscribers.disabled = !!emailedAt;
  form.email_subscribers.checked = !emailedAt;
  emailNote.textContent = emailedAt
    ? "Already emailed to subscribers on " + new Date(emailedAt).toLocaleString("en-ZA") + "."
    : "Sent once, the first time it's saved as Published.";
}

function openPanel() { form.classList.add("open"); form.scrollIntoView({ behavior: "smooth", block: "start" }); }
function closePanel() {
  form.classList.remove("open");
  form.reset();
  form.id.value = "";
  setEmailState(null);
  status.textContent = "";
  status.className = "form-status";
}

addBtn.addEventListener("click", () => { form.reset(); form.id.value = ""; setEmailState(null); openPanel(); });
cancelBtn.addEventListener("click", closePanel);

function statusBadge(row) {
  if (!row.is_published) return '<span class="badge no">Draft</span>';
  if (row.closing_date && row.closing_date < today()) return '<span class="badge no">Closed</span>';
  return '<span class="badge yes">Live</span>';
}

async function loadRows() {
  const { data, error } = await supabase
    .from(TABLE)
    .select("*")
    .order("created_at", { ascending: false });

  if (error) {
    tbody.innerHTML = `<tr><td colspan="5">Failed to load: ${escapeHtml(error.message)}</td></tr>`;
    return;
  }
  if (!data || data.length === 0) {
    tbody.innerHTML = '<tr><td colspan="5">No vacancies yet. Click "+ Add Vacancy" to post one.</td></tr>';
    return;
  }

  tbody.innerHTML = data.map((row) => `
    <tr data-row="${escapeHtml(row.id)}">
      <td>${escapeHtml(row.title)}${row.emailed_at ? '<br><small style="color:var(--text-muted)">Emailed to subscribers</small>' : ""}</td>
      <td>${escapeHtml(row.employment_type || "")}</td>
      <td>${escapeHtml(formatDate(row.closing_date))}</td>
      <td>${statusBadge(row)}</td>
      <td class="actions">
        <button class="btn btn-outline on-light btn-sm" data-edit-btn>Edit</button>
        <button class="btn btn-danger btn-sm" data-delete-btn>Delete</button>
      </td>
    </tr>
  `).join("");

  tbody.querySelectorAll("[data-edit-btn]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const row = data.find((r) => String(r.id) === String(btn.closest("tr").dataset.row));
      if (!row) return;
      form.id.value = row.id;
      form.title.value = row.title || "";
      form.employment_type.value = row.employment_type || "Full-time";
      form.location.value = row.location || "";
      form.closing_date.value = row.closing_date || "";
      form.apply_email.value = row.apply_email || "";
      form.description.value = row.description || "";
      form.requirements.value = row.requirements || "";
      form.how_to_apply.value = row.how_to_apply || "";
      form.is_published.checked = !!row.is_published;
      setEmailState(row.emailed_at);
      openPanel();
    });
  });

  tbody.querySelectorAll("[data-delete-btn]").forEach((btn) => {
    btn.addEventListener("click", async () => {
      if (btn.dataset.confirming !== "true") {
        btn.dataset.confirming = "true";
        const original = btn.textContent;
        btn.textContent = "Confirm?";
        setTimeout(() => {
          if (btn.dataset.confirming === "true") {
            btn.dataset.confirming = "false";
            btn.textContent = original;
          }
        }, 3000);
        return;
      }
      const { error } = await supabase.from(TABLE).delete().eq("id", btn.closest("tr").dataset.row);
      if (error) { showNotice("Error: " + error.message, true); return; }
      loadRows();
    });
  });
}

form.addEventListener("submit", async (e) => {
  e.preventDefault();
  status.textContent = "";
  status.className = "form-status";
  const submitBtn = form.querySelector('button[type="submit"]');
  submitBtn.disabled = true;

  try {
    const payload = {
      title: form.title.value.trim(),
      employment_type: form.employment_type.value || null,
      location: form.location.value.trim() || null,
      closing_date: form.closing_date.value || null,
      apply_email: form.apply_email.value.trim() || null,
      description: form.description.value.trim() || null,
      requirements: form.requirements.value.trim() || null,
      how_to_apply: form.how_to_apply.value.trim() || null,
      is_published: form.is_published.checked,
    };

    let id = form.id.value;
    if (id) {
      const { error } = await supabase.from(TABLE).update(payload).eq("id", id);
      if (error) throw error;
    } else {
      const { data, error } = await supabase.from(TABLE).insert(payload);
      if (error) throw error;
      id = Array.isArray(data) ? data[0] : null;
    }

    const wantsEmail = form.email_subscribers.checked && !form.email_subscribers.disabled && payload.is_published && !editingEmailedAt;
    closePanel();
    if (wantsEmail && id) {
      showNotice("Saved. Emailing subscribers…");
      const result = await emailSubscribers("vacancy", id);
      showNotice(result.message, !result.ok);
    } else {
      showNotice(payload.is_published ? "Vacancy saved and live on the website." : "Saved as a draft (not visible on the website yet).");
    }
    loadRows();
  } catch (err) {
    status.textContent = "Error: " + err.message;
    status.classList.add("error");
  } finally {
    submitBtn.disabled = false;
  }
});

(async function init() {
  const session = await requireAuth();
  if (!session) return;
  showAdminEmail(session);
  setEmailState(null);
  loadRows();
})();
