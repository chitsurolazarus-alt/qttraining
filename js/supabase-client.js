// Data client for the QT Training site + admin dashboard.
//
// The site used to talk to Supabase. It now talks to its own PHP + MySQL API
// in /api on the cPanel hosting. This file keeps the same `supabase.from(...)`
// style interface so every page script works unchanged:
//   supabase.from("courses").select("title").eq("x", 1).order("y").limit(5)
//   supabase.from("t").insert(row) / .update(vals).eq("id", id) / .delete().eq(...)
//   supabase.from("t").upsert(rows, { onConflict: "key" })
//   supabase.auth.getSession() / signInWithPassword() / signOut()
//   supabase.storage.from(bucket).upload(path, file) / getPublicUrl(path)

const API_BASE = new URL("../api/", import.meta.url).href;

async function callApi(endpoint, options = {}) {
  try {
    const res = await fetch(API_BASE + endpoint, {
      credentials: "same-origin",
      ...options,
    });
    let body = null;
    try { body = await res.json(); } catch { body = null; }
    if (!res.ok) {
      const err = body?.error || {};
      return { body: null, error: { message: err.message || `Request failed (${res.status})`, code: err.code || null, status: res.status } };
    }
    return { body, error: null };
  } catch (e) {
    return { body: null, error: { message: "Network error: " + e.message, code: null, status: 0 } };
  }
}

class QueryBuilder {
  constructor(table) {
    this.req = { table, action: "select", filters: [], order: [] };
  }

  select(columns = "*", opts = {}) {
    // After insert/update, .select() is only used to return rows; keep the action.
    if (this.req.action === "select") {
      this.req.columns = columns;
      if (opts.count) this.req.count = opts.count;
      if (opts.head) this.req.head = true;
    }
    return this;
  }
  insert(values) { this.req.action = "insert"; this.req.values = values; return this; }
  upsert(values, opts = {}) { this.req.action = "upsert"; this.req.values = values; if (opts.onConflict) this.req.onConflict = opts.onConflict; return this; }
  update(values) { this.req.action = "update"; this.req.values = values; return this; }
  delete() { this.req.action = "delete"; return this; }

  _f(col, op, val) { this.req.filters.push([col, op, val]); return this; }
  eq(c, v) { return this._f(c, "eq", v); }
  neq(c, v) { return this._f(c, "neq", v); }
  gt(c, v) { return this._f(c, "gt", v); }
  gte(c, v) { return this._f(c, "gte", v); }
  lt(c, v) { return this._f(c, "lt", v); }
  lte(c, v) { return this._f(c, "lte", v); }
  like(c, v) { return this._f(c, "like", v); }
  ilike(c, v) { return this._f(c, "ilike", v); }
  is(c, v) { return this._f(c, "is", v); }
  in(c, v) { return this._f(c, "in", v); }

  order(column, opts = {}) {
    const ascending = opts.ascending !== false;
    this.req.order.push([column, ascending, opts.nullsFirst ?? null]);
    return this;
  }
  limit(n) { this.req.limit = n; return this; }

  single() { this._single = "single"; this.req.limit = 1; return this; }
  maybeSingle() { this._single = "maybe"; this.req.limit = 1; return this; }

  async _run() {
    const { body, error } = await callApi("query.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(this.req),
    });
    if (error) return { data: null, error, count: null };
    let data = body.data ?? null;
    if (this._single && Array.isArray(data)) {
      data = data[0] ?? null;
      if (!data && this._single === "single") {
        return { data: null, error: { message: "No rows found", code: "PGRST116" }, count: body.count ?? null };
      }
    }
    return { data, error: null, count: body.count ?? null };
  }

  then(resolve, reject) { return this._run().then(resolve, reject); }
  catch(reject) { return this._run().catch(reject); }
}

const auth = {
  async getSession() {
    const { body, error } = await callApi("auth.php", { method: "GET" });
    return { data: { session: body?.session ?? null }, error };
  },
  async getUser() {
    const { data, error } = await auth.getSession();
    return { data: { user: data.session?.user ?? null }, error };
  },
  async signInWithPassword({ email, password }) {
    const { body, error } = await callApi("auth.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "login", email, password }),
    });
    return { data: { session: body?.session ?? null, user: body?.session?.user ?? null }, error };
  },
  async signOut() {
    const { error } = await callApi("auth.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "logout" }),
    });
    return { error };
  },
  async updatePassword(newPassword) {
    const { error } = await callApi("auth.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "change_password", new_password: newPassword }),
    });
    return { error };
  },
};

// Remembers the real URL returned by the server for each uploaded path.
const uploadedUrls = new Map();

const storage = {
  from(_bucket) {
    return {
      async upload(path, file) {
        const folder = String(path).split("/")[0] || "misc";
        const form = new FormData();
        form.append("file", file);
        form.append("folder", folder);
        const { body, error } = await callApi("upload.php", { method: "POST", body: form });
        if (error) return { data: null, error };
        uploadedUrls.set(path, body.publicUrl);
        return { data: { path: body.path }, error: null };
      },
      getPublicUrl(path) {
        const publicUrl = uploadedUrls.get(path) || new URL("../uploads/" + path, API_BASE).href;
        return { data: { publicUrl } };
      },
    };
  },
};

export const supabase = {
  from: (table) => new QueryBuilder(table),
  auth,
  storage,
};
