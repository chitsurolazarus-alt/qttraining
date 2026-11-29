import { supabase } from "./supabase-client.js";

function escapeHtml(str) {
  const div = document.createElement("div");
  div.textContent = str == null ? "" : String(str);
  return div.innerHTML;
}

function renderGroups(courses) {
  const wrap = document.querySelector("[data-course-groups]");
  if (!wrap) return;

  if (!courses || courses.length === 0) {
    wrap.innerHTML = '<p class="empty-state">Course listings are being updated. Please check back soon, or contact us directly.</p>';
    return;
  }

  const byCategory = new Map();
  courses.forEach((c) => {
    if (!byCategory.has(c.category)) byCategory.set(c.category, []);
    byCategory.get(c.category).push(c);
  });

  let html = "";
  byCategory.forEach((items, category) => {
    // Only show the Credits column when at least one course in the group has credits.
    const showCredits = items.some((c) => c.credits !== null && c.credits !== undefined && c.credits !== "" && Number(c.credits) > 0);
    html += `<div class="course-group">
      <h3>${escapeHtml(category)}</h3>
      <table class="course-table">
        <thead>
          <tr><th>Qualification</th><th>ID / Code</th><th>NQF Level</th>${showCredits ? "<th>Credits</th>" : ""}</tr>
        </thead>
        <tbody>
          ${items.map((c) => `
            <tr>
              <td>${escapeHtml(c.title)}</td>
              <td>${c.code ? escapeHtml(c.code) : '<span style="color:var(--text-muted)">&mdash;</span>'}</td>
              <td>${c.nqf_level ? `<span class="pill">NQF ${escapeHtml(c.nqf_level)}</span>` : ""}</td>
              ${showCredits ? `<td>${c.credits ? escapeHtml(c.credits) : ""}</td>` : ""}
            </tr>
          `).join("")}
        </tbody>
      </table>
    </div>`;
  });

  wrap.innerHTML = html;
}

async function loadCourses() {
  const { data, error } = await supabase
    .from("courses")
    .select("category, title, code, nqf_level, credits, sort_order")
    .order("category", { ascending: true })
    .order("sort_order", { ascending: true });

  if (error) {
    console.error(error);
    renderGroups([]);
    return;
  }
  renderGroups(data);
}

loadCourses();
