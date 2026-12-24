<template>
  <div class="studio overflow-y-auto">
    <main class="mx-auto p-6">
      <header class="flex flex-wrap gap-3 justify-between items-center mb-5">
        <div>
          <div class="text-xs font-semibold tracking-widest uppercase muted">{{ name }}</div>
          <h1 class="text-2xl font-semibold">Model &amp; Resource Studio</h1>
          <p class="muted mt-1">Created by <strong>Oggie Sutrisna</strong></p>
        </div>
        <button @click="refresh" :disabled="busy">Refresh project</button>
      </header>
      <div v-if="busy" role="status" class="mb-3">Working…</div>
      <div v-if="error" role="alert" class="mb-4 p-3 rounded select-text break-words bg-red-100 text-red-900">{{ error }}</div>
      <template v-if="info">
        <div class="flex flex-wrap gap-2 mb-5 text-xs">
          <span v-for="item in facts" :key="item" class="pill">{{ item }}</span>
        </div>
        <section v-if="created.length">
          <h2>Created {{ created.length }} files</h2>
          <div v-if="migration" class="my-4">
            <template v-if="!outcome">
              <p class="mb-2">Review the migration and database settings first. This runs only the new migration.</p>
              <button class="primary" :disabled="busy" @click="runMigration">Run migration</button>
            </template>
            <div v-else :role="outcome.failed ? 'alert' : 'status'">
              <strong>{{ outcome.failed ? 'Migration failed. Check the database for partial changes before retrying manually.' : 'Migration command completed.' }}</strong>
              <pre class="select-text mt-2 p-3 rounded whitespace-pre-wrap break-words text-sm">{{ outcome.output }}</pre>
            </div>
          </div>
          <button v-for="file in created" :key="file" class="block mb-2 text-left break-all" @click="reveal(file)">Reveal {{ file }}</button>
          <button @click="editor">Open project in editor</button>
          <button class="primary ml-2" :disabled="busy" @click="refresh">Start another</button>
        </section>
        <section v-else-if="preview">
          <div class="flex flex-wrap justify-between items-center gap-3">
            <h2>Review {{ Object.keys(preview.files).length }} new files</h2>
            <div>
              <button :disabled="busy" @click="preview = null; error = ''">Back to design</button>
              <button class="primary ml-2" :disabled="busy" @click="save">Create files</button>
            </div>
          </div>
          <p class="my-3 muted">Check the fields, permissions and relationships. Creating files does not run migrations or overwrite files.</p>
          <details v-for="(code, file) in preview.files" :key="file" open>
            <summary class="py-2 cursor-pointer font-mono text-sm break-all">{{ file }}</summary>
            <pre class="select-text p-4 rounded text-xs leading-5 overflow-auto">{{ code }}</pre>
          </details>
        </section>
        <form v-else @submit.prevent="review">
          <fieldset :disabled="busy">
            <section>
              <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h2>1 · Eloquent model</h2>
                <div>
                  <button type="button" :aria-pressed="!draft.existing" @click="reset(false)">New model</button>
                  <button type="button" :aria-pressed="draft.existing" :disabled="!info.panels.length || !info.models.length" @click="reset(true)">Existing model</button>
                </div>
              </div>
              <div class="flex items-center flex-wrap gap-4">
                <label v-if="draft.existing">Model
                  <select v-model="draft.name" required @change="inspect">
                    <option value="" disabled>Select a model</option>
                    <option v-for="m in info.models" :key="m">{{ m }}</option>
                  </select>
                </label>
                <template v-else>
                  <label>Model name <input v-model.trim="draft.name" required pattern="[A-Z][A-Za-z0-9]*" placeholder="Product" :aria-invalid="reservedMatch" :aria-describedby="reservedMatch ? 'model-help' : undefined" /></label>
                  <label><input type="checkbox" v-model="draft.soft" /> Soft deletes</label>
                </template>
              </div>
              <div v-if="reservedMatch" id="model-help" role="alert" class="mt-3">
                PHP reserves the word Match. Choose a different model name.
                <button type="button" class="ml-2" @click="draft.name = 'WrestlingMatch'">Use WrestlingMatch</button>
              </div>
              <p class="muted mt-3">{{ draft.existing ? 'Review suggested fillable fields and types. Only include fields administrators may view and edit.' : 'Includes a migration with an auto-incrementing ID and timestamps. All fields below are fillable.' }}</p>
            </section>
            <section>
              <div class="flex flex-wrap gap-2 justify-between items-center mb-3">
                <h2>2 · Fields <span class="pill">{{ draft.fields.length }}</span></h2>
                <div v-if="draft.resource">
                  <button v-for="mode in ['Form', 'Table', 'Schema']" :key="mode" type="button" :aria-pressed="mode === layout" @click="layout = mode">{{ mode }}</button>
                </div>
                <button v-if="!draft.resource || layout === 'Schema'" type="button" @click="add()">+ Add field</button>
              </div>
              <field-designer v-if="draft.resource && layout !== 'Schema'" :draft="draft" :models="info.models" :icons="info.icons" :types="types" :layout="layout" @add="add" />
              <div v-else class="overflow-x-auto">
                <table class="w-full text-left">
                  <thead class="muted text-xs"><tr><th>Column</th><th>Type</th><th v-if="!draft.existing">Default</th><th>Nullable</th><th>Unique</th><th></th></tr></thead>
                  <tbody>
                    <tr v-for="(f,i) in draft.fields" :key="i">
                      <td><input required pattern="[a-z][a-z0-9_]{0,62}" v-model.trim="f.name" :aria-label="'Column '+(i+1)" placeholder="name" class="w-full"/></td>
                      <td>
                        <select v-model="f.type" :aria-label="'Type '+(i+1)" @change="f.default = ''; f.search = f.type === 'string'">
                          <option v-for="type in types" :key="type">{{ type }}</option>
                          <option v-if="!draft.existing && info.models.length" value="foreignId">Belongs to</option>
                        </select>
                        <select v-if="f.type === 'foreignId'" v-model="f.target" required :aria-label="'Related model '+(i+1)">
                          <option value="" disabled>Related model</option>
                          <option v-for="m in info.models" :key="m">{{ m }}</option>
                        </select>
                      </td>
                      <td v-if="!draft.existing">
                        <input v-if="['string','integer','decimal','boolean'].includes(f.type)" class="w-full" v-model="f.default" :aria-label="'Default '+(i+1)" :placeholder="f.type === 'boolean' ? '0 or 1' : 'Optional'" />
                      </td>
                      <td><input type="checkbox" :aria-label="'Nullable '+(i+1)" v-model="f.nullable" /></td>
                      <td><input type="checkbox" :aria-label="'Unique '+(i+1)" v-model="f.unique" /></td>
                      <td><button type="button" :aria-label="'Remove field '+(i+1)" @click="draft.fields.splice(i,1)">×</button></td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <p class="mt-3 muted">Decimal uses 12 digits and 2 decimal places. Use step 3 to connect records. Enter each connection only once.</p>
            </section>
            <section>
              <relationship-designer :draft="draft" :models="info.models" :tables="info.tables || {}" :migrations="info.migrations || []" :methods="info.relationships?.[draft.name] || []" @inspect="suggestColumns" />
            </section>
            <section>
              <h2>4 · Filament resource</h2>
              <p v-if="!info.panels.length" class="mt-3 muted">Requires a Filament 4 or 5 panel with resource discovery under app/. Model and migration generation is available independently.</p>
              <template v-else>
                <label class="my-3 block"><input type="checkbox" v-model="draft.resource" :disabled="draft.existing" /> Generate a resource with a form and table</label>
                <div v-if="draft.resource" class="flex items-center gap-4 flex-wrap">
                  <label>Panel
                    <select v-model="draft.panel">
                      <option v-for="(p,i) in info.panels" :key="i" :value="i">{{ p.id }} · {{ p.path }}</option>
                    </select>
                  </label>
                  <label>Record title
                    <select v-model="draft.title">
                      <option value="">Automatic</option>
                      <option v-for="(field, i) in draft.fields.filter(f => f.name)" :key="i">{{ field.name }}</option>
                    </select>
                  </label>
                  <label>Layout
                    <select v-model="draft.separate">
                      <option :value="false">Dialogs</option>
                      <option :value="true">Separate pages</option>
                    </select>
                  </label>
                  <label><input type="checkbox" v-model="draft.view" /> Include view action</label>
                </div>
                <div v-if="draft.resource" class="navigation">
                  <div>
                    <h3 class="font-semibold">Sidebar appearance</h3>
                    <p class="muted mt-1">Use the same group name to put resources together. Lower numbers appear first.</p>
                    <div class="settings">
                      <label>Navigation group
                        <input list="resource-groups" v-model.trim="draft.group" placeholder="e.g. Competition" />
                        <datalist id="resource-groups"><option v-for="g in info.panels[draft.panel].groups" :key="g" :value="g"></option></datalist>
                      </label>
                      <label>Menu label<input v-model="draft.navigationLabel" placeholder="Automatic" /></label>
                      <label>Order<input type="number" v-model="draft.sort" step="1" placeholder="Automatic" /></label>
                    </div>
                    <icon-picker v-if="info.icons" v-model="draft.icon" :icons="info.icons" />
                    <p class="muted mt-2" v-else>Outline icons are unavailable in this project.</p>
                  </div>
                  <div class="sidebar">
                    <div class="muted text-xs uppercase tracking-widest">Sidebar preview</div>
                    <strong v-if="draft.group" class="block mt-5">{{ draft.group }}</strong>
                    <div class="entry">
                      <img v-if="draft.icon" :src="info.icons[draft.icon]" alt="" />
                      {{ draft.navigationLabel.trim() || draft.name || 'Resource' }}
                    </div>
                    <p v-if="!draft.navigationLabel.trim()" class="mt-2 muted">Filament will generate the plural label.</p>
                  </div>
                </div>
                <p v-if="draft.resource" class="muted mt-3">Review model policies before deploying. Filament may allow access when no policy exists.</p>
              </template>
            </section>
            <div class="text-right"><button class="primary" :disabled="busy || reservedMatch || !(draft.fields.length || draft.relationships.length)">Preview PHP →</button></div>
          </fieldset>
        </form>
      </template>
    </main>
  </div>
</template>

<script>
import { mapState } from "vuex";
import FieldDesigner from "@/components/FieldDesigner.vue";
import IconPicker from "@/components/IconPicker.vue";
import RelationshipDesigner from "@/components/RelationshipDesigner.vue";

export default {
  name: "Studio",
  components: { FieldDesigner, RelationshipDesigner, IconPicker },
  data() {
    return {
      info: null, busy: false, error: "", draft: {}, preview: null, created: [], migration: null, outcome: null, layout: "Form",
      types: ["string", "text", "integer", "decimal", "boolean", "date", "dateTime", "json"]
    };
  },
  computed: {
    ...mapState(["dir", "name", "project"]),
    reservedMatch() {
      return !this.draft.existing && /^match$/i.test(this.draft.name);
    },
    facts() {
      const p = this.info;
      const count = (n, noun) => n + " " + noun + (n === 1 ? "" : "s");
      return ["Laravel " + p.laravel, "PHP " + p.php, p.filament ? "Filament " + p.filament : "No Filament", count(p.models.length, "model"), count(p.resources.length, "resource")];
    }
  },
  watch: {
    project: { immediate: true, handler: "refresh" },
    "draft.fields": {
      deep: true,
      handler(fields) {
        if (this.draft.title && !fields.some(f => f.name === this.draft.title)) this.draft.title = "";
      }
    }
  },
  methods: {
    async request(payload, done) {
      const project = this.project;
      this.busy = true;
      this.error = "";
      try {
        const result = await window.kit.studio({ dir: this.dir, ...payload });
        if (project === this.project) done(result);
      } catch (e) {
        if (project === this.project) {
          this.error = e.message;
          this.$el.scrollTop = 0;
        }
      } finally {
        if (project === this.project) this.busy = false;
      }
    },
    refresh() {
      this.info = this.preview = null;
      this.created = [];
      this.migration = this.outcome = null;
      if (this.project) this.request({}, info => {
        this.info = info;
        this.reset(false);
      });
    },
    reset(existing) {
      this.error = "";
      this.layout = "Form";
      this.draft = { existing, name: "", soft: false, fields: [], relationships: [], resource: !!this.info.panels.length, panel: 0, group: "", icon: "", navigationLabel: "", sort: "", view: true, title: "", separate: false };
      if (!existing) this.add();
    },
    add(name = "", type = "string") {
      this.draft.fields.push({ name, type, target: "", nullable: false, unique: false, default: "", label: "", wide: false, inTable: true, sort: true, search: type === "string" });
    },
    inspect() {
      this.draft.fields = [];
      this.draft.relationships = [];
      this.draft.title = "";
      this.request({ inspect: this.draft.name }, fields => fields.forEach(field => this.add(field.name, field.type)));
    },
    suggestColumns(link) {
      this.request({ inspect: link.target }, fields => {
        link.columns = fields.filter(field => field.type === "string" && !field.name.endsWith("_id")).map(field => field.name);
      });
    },
    review() {
      if (this.reservedMatch) return;
      if (this.draft.resource && this.draft.fields.some(f => f.section && !f.section.name.trim())) {
        this.error = "Give each section a title in the Form view or remove the section.";
        this.layout = "Form";
        this.$el.scrollTop = 0;
        return;
      }
      if (this.draft.fields.some(f => !/^[a-z][a-z0-9_]{0,62}$/.test(f.name) || (f.type === "foreignId" && !f.target))) {
        this.layout = "Schema";
        this.error = "Check the column names and related models in Schema. Every field needs a valid name.";
        this.$el.scrollTop = 0;
        return;
      }
      const draft = JSON.parse(JSON.stringify(this.draft));
      draft.path = this.info.panels[draft.panel]?.path;
      this.request({ draft }, result => {
        this.preview = result;
        this.$el.scrollTop = 0;
      });
    },
    save() {
      this.request({ save: this.preview.id }, result => {
        this.created = result.created;
        this.migration = result.file;
      });
    },
    runMigration() {
      this.request({ migrate: this.preview.id }, result => { this.outcome = result; });
    },
    reveal(file) { window.kit.showItemInFolder(file); },
    editor() { window.kit.openInEditor(this.dir); }
  }
};
</script>

<style scoped>
.studio { --line:#d8dfe7; --panel:white; --muted:#526179; --accent:#195dbf; background:#f4f6fa; color:#182537; font-size:14px; }
.dark .studio { --line:#404d63; --panel:#202b3e; --muted:#bcc9df; --accent:#92c5ff; background:#151d2b; color:#edf3ff; color-scheme:dark; }
main { max-width:1250px; }
.navigation { margin-top:20px; padding-top:16px; border-top:1px solid var(--line); display:grid; grid-template-columns:2fr 1fr; gap:20px; align-items:start; }
.settings { display:grid; grid-template-columns:2fr 2fr 1fr; gap:10px; margin:14px 0; }
.settings input { display:block; width:100%; margin-top:5px; }
.sidebar { padding:18px; border-radius:10px; border:1px solid var(--line); overflow-wrap:anywhere; }
.entry { display:flex; gap:10px; align-items:center; margin-top:10px; padding:10px; color:var(--accent); border-radius:7px; background:color-mix(in srgb,var(--accent) 10%,var(--panel)); font-weight:600; }
.entry img { width:21px; height:21px; }
.dark .entry img { filter:invert(1); }
@media(max-width:850px) { .navigation,.settings { grid-template-columns:1fr; } }
section { background:var(--panel); border:1px solid var(--line); border-radius:12px; padding:20px; margin-bottom:16px; }
h2 { font-size:17px; font-weight:600; }
.muted { color:var(--muted); font-size:13px; }
.pill, button, select, input:not([type=checkbox]) { background:var(--panel); border:1px solid var(--line); border-radius:7px; padding:7px 11px; font-size:14px; }
select { padding-right:32px; max-width:100%; }
input[type=checkbox] { border-radius:4px; margin:0 5px; color:#2563eb; }
.pill { font-size:12px; color:var(--accent); font-weight:600; }
button { font-weight:500; }
button:hover, button[aria-pressed=true] { border-color:var(--accent); color:var(--accent); }
button:disabled { opacity:.5; cursor:not-allowed; }
button.primary { background:#205cca; border-color:#205cca; color:white; padding:9px 18px; }
button.primary:hover { background:#194ea8; }
td, th { padding:5px; }
td input:not([type=checkbox]) { min-width:130px; }
pre { background:#101a2a; color:#cef2e4; }
</style>
