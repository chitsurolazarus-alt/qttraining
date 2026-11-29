import { supabase } from "./supabase-client.js";
import { attachNewsletterForm } from "./newsletter.js";

function escapeHtml(str) {
  const div = document.createElement("div");
  div.textContent = str == null ? "" : String(str);
  return div.innerHTML;
}

function formatDate(iso) {
  return new Date(iso + "T00:00:00").toLocaleDateString("en-ZA", { year: "numeric", month: "long", day: "numeric" });
}

function today() {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

function render(v) {
  const reqs = (v.requirements || "").split(/\r?\n/).map((s) => s.replace(/^[-*•\s]+/, "").trim()).filter(Boolean);
  const subject = encodeURIComponent("Application: " + v.title);
  const meta = [v.employment_type, v.location].filter(Boolean).map(escapeHtml).join(" &middot; ");
  return `
    <article class="vacancy-card" id="v-${escapeHtml(v.id)}">
      <div class="vacancy-head">
        <div>
          <h3>${escapeHtml(v.title)}</h3>
          ${meta ? `<div class="vacancy-meta">${meta}</div>` : ""}
        </div>
        <span class="vacancy-closing">${v.closing_date ? "Closes " + escapeHtml(formatDate(v.closing_date)) : "Open until filled"}</span>
      </div>
      ${v.description ? `<p class="vacancy-desc">${escapeHtml(v.description).replace(/\n/g, "<br>")}</p>` : ""}
      ${reqs.length ? `<h4>Requirements</h4><ul class="vacancy-reqs">${reqs.map((r) => `<li>${escapeHtml(r)}</li>`).join("")}</ul>` : ""}
      ${(v.how_to_apply || v.apply_email) ? `
        <div class="vacancy-apply">
          ${v.how_to_apply ? `<p>${escapeHtml(v.how_to_apply).replace(/\n/g, "<br>")}</p>` : ""}
          ${v.apply_email ? `<a class="btn btn-primary btn-sm" href="mailto:${escapeHtml(v.apply_email)}?subject=${subject}">Apply: ${escapeHtml(v.apply_email)}</a>` : ""}
        </div>` : ""}
    </article>`;
}

async function loadVacancies() {
  const target = document.querySelector("[data-vacancies]");
  if (!target) return;
  const { data, error } = await supabase
    .from("vacancies")
    .select("id, title, location, employment_type, description, requirements, how_to_apply, apply_email, closing_date")
    .eq("is_published", true)
    .order("closing_date", { ascending: true, nullsFirst: false });

  const open = (data || []).filter((v) => !v.closing_date || v.closing_date >= today());
  if (error || open.length === 0) {
    target.innerHTML = '<p class="empty-state">There are no open vacancies right now. Subscribe below and we\'ll email you when we\'re hiring.</p>';
    return;
  }
  target.innerHTML = open.map(render).join("");
  if (location.hash) document.querySelector(location.hash)?.scrollIntoView({ behavior: "smooth", block: "start" });
}

loadVacancies();
attachNewsletterForm("[data-newsletter-form]");
