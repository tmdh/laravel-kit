<template>
  <div class="relationships">
    <div class="row">
      <h2>3 · Relationships</h2>
      <button type="button" class="add" :disabled="!canAdd" @click="draft.relationships.push(blank())">+ Add relationship</button>
    </div>
    <p class="hint">Optional. Connect related models, such as WrestlingMatch and Wrestler.</p>
    <details class="guide">
      <summary>Show me examples</summary>
      <div class="examples">
        <div v-for="(choice, kind) in choices" :key="kind">
          <strong>{{ choice.example }}</strong>
          <p>{{ choice.why }}</p>
          <code>{{ kind }}()</code>
        </div>
      </div>
      <p class="hint">Post → Author and Author → Post describe the same link. Both use the author_id column on Post. Each side has its own method.</p>
    </details>
    <p v-if="!draft.name" class="hint">First, name or select your model in step 1.</p>
    <p v-else-if="!models.length" class="hint">First create the other model, then refresh Studio to connect it here.</p>
    <p v-else-if="draft.existing && !methods.length" class="hint">
      No supported relationship methods found on {{ draft.name }}. Studio can reuse public methods that declare a return type such as HasMany. It does not rewrite existing models.
    </p>

    <article v-for="(r, i) in draft.relationships" :key="i">
      <div class="row card-head">
        <strong>Connection {{ i + 1 }} · {{ draft.name || 'This model' }}<template v-if="r.target"> → {{ r.target }}</template></strong>
        <button type="button" :aria-label="'Remove connection ' + (i + 1)" @click="draft.relationships.splice(i, 1)">Remove</button>
      </div>

      <div class="options">
        <label v-if="draft.existing">Which existing method should Studio use?
          <select v-model="r.method" required @change="useMethod(r)">
            <option value="" disabled>Choose a method</option>
            <option v-for="m in methods" :key="m.method" :value="m.method">{{ m.method }}() · {{ choices[m.kind].name }}</option>
          </select>
        </label>
        <label>1. Which model does {{ draft.name || 'this model' }} connect to?
          <select v-model="r.target" required @change="changeTarget(r)">
            <option value="" disabled>Choose another model</option>
            <option v-for="m in models" :key="m">{{ m }}</option>
          </select>
        </label>
      </div>

      <div v-if="!draft.existing && r.target" class="options questions">
        <label>2. One {{ draft.name }} can connect to:
          <select required v-model="r.forward" @change="choose(r)">
            <option value="" disabled>Choose how many</option>
            <option value="one">Only 1 {{ r.target }}</option>
            <option value="many">Multiple {{ r.target }} records</option>
          </select>
        </label>
        <label>3. And one {{ r.target }} can connect to:
          <select required v-model="r.reverse" @change="choose(r)">
            <option value="" disabled>Choose how many</option>
            <option value="one">Only 1 {{ draft.name }}</option>
            <option value="many">Multiple {{ draft.name }} records</option>
          </select>
        </label>
      </div>

      <template v-if="r.kind && r.target">
        <div class="answer" aria-live="polite">
          <div class="answer-head">
            <div class="diagram">
              <strong>{{ draft.name }}</strong>
              <span>{{ choices[r.kind].ratio }}</span>
              <strong>{{ r.target }}</strong>
            </div>
            <span class="kind-badge">{{ choices[r.kind].name }} · <code>{{ r.kind }}()</code></span>
          </div>
          <p class="explain">{{ explain(r) }}</p>

          <div class="visual-grid" :class="{ single: !draft.resource }">
            <div class="visual-box">
              <div class="box-title">How the database stores this</div>
              <div class="schema-flow">
                <div class="db-table">
                  <div class="db-name">{{ localTable() }}</div>
                  <div class="db-col">id</div>
                  <div v-if="r.kind === 'belongsTo'" class="db-col db-key">
                    {{ storageName(r) }} <span class="tag">FK</span>
                  </div>
                </div>
                <template v-if="r.kind === 'belongsToMany'">
                  <span class="arrow" aria-hidden="true">↔</span>
                  <div class="db-table db-pivot">
                    <div class="db-name">{{ storageName(r) }} <span class="tag">Pivot</span></div>
                    <div class="db-col db-key">{{ snake(draft.name) }}_id</div>
                    <div class="db-col db-key">{{ snake(r.target) }}_id</div>
                  </div>
                  <span class="arrow" aria-hidden="true">↔</span>
                </template>
                <span v-else class="arrow" aria-hidden="true">{{ r.kind === 'belongsTo' ? '→' : '←' }}</span>
                <div class="db-table">
                  <div class="db-name">{{ targetTable(r) }}</div>
                  <div class="db-col">id</div>
                  <div v-if="r.kind === 'hasOne' || r.kind === 'hasMany'" class="db-col db-key">
                    {{ storageName(r) }} <span class="tag">{{ r.kind === 'hasOne' ? 'Unique FK' : 'FK' }}</span>
                  </div>
                  <div v-if="r.title && r.title !== 'id'" class="db-col">{{ r.title }}</div>
                </div>
              </div>
              <p class="box-caption">{{ storage(r) }}</p>
            </div>

            <div v-if="draft.resource" class="visual-box">
              <div class="box-title">What users see in Filament</div>
              <div class="ui-mock">
                <template v-if="r.kind === 'belongsToMany'">
                  <div class="mock-label">{{ humanLabel(methodName(r)) }}</div>
                  <div class="mock-input chips">
                    <span class="chip">{{ sampleValue(r, 1) }} ×</span>
                    <span class="chip">{{ sampleValue(r, 2) }} ×</span>
                  </div>
                  <div class="mock-table">Table column: <strong>{{ humanLabel(snake(methodName(r)) + '_count') }}</strong> → <code>2</code></div>
                </template>
                <template v-else-if="r.kind === 'belongsTo'">
                  <div class="mock-label">{{ humanLabel(methodName(r)) }}<span v-if="!r.nullable" class="req"> *</span><span v-else class="opt"> (Optional)</span></div>
                  <div class="mock-input select-mock"><span>{{ sampleValue(r, 1) }}</span><span aria-hidden="true">▾</span></div>
                  <div class="mock-table">Table column: <strong>{{ humanLabel(methodName(r)) }}</strong> → <code>{{ sampleValue(r, 1) }}</code></div>
                </template>
                <template v-else-if="r.kind === 'hasMany'">
                  <template v-if="r.edit">
                    <div class="mock-label">{{ humanLabel(methodName(r)) }} (repeatable rows)</div>
                    <div class="mock-input">{{ sampleValue(r, 1) }}</div>
                  </template>
                  <div class="mock-table">Table column: <strong>{{ humanLabel(snake(methodName(r)) + '_count') }}</strong> → <code>3</code></div>
                </template>
                <template v-else-if="r.kind === 'hasOne'">
                  <template v-if="r.edit">
                    <div class="mock-label">{{ humanLabel(methodName(r)) }} section</div>
                    <div class="mock-input">{{ sampleValue(r, 1) }}</div>
                  </template>
                  <div class="mock-table">Table column: <strong>{{ humanLabel(methodName(r)) }}</strong> → <code>{{ sampleValue(r, 1) }}</code></div>
                </template>
              </div>
              <p class="box-caption">{{ choices[r.kind].ui }}</p>
            </div>
          </div>
        </div>

        <p v-if="draft.existing" class="hint">Studio verifies that {{ r.method }}() points to {{ r.target }} during preview. It only creates new resource files.</p>
        <template v-else>
          <div v-if="r.kind !== 'belongsTo'" class="db-choice">
            <div class="step-label">
              Should Studio create the
              <template v-if="r.kind === 'belongsToMany'"><code>{{ storageName(r) }}</code> linking table?</template>
              <template v-else><code>{{ storageName(r) }}</code> column on <code>{{ targetTable(r) }}</code>?</template>
            </div>
            <p v-if="r.kind === 'belongsToMany'" class="detect-note" :class="{ found: pivotExists(r) }">
              <template v-if="pivotExists(r)">
                Found an existing migration for <code>{{ storageName(r) }}</code> in <code>database/migrations/</code>. Choose "Already exists" to reuse it.
              </template>
              <template v-else>
                No migration for <code>{{ storageName(r) }}</code> was found in <code>database/migrations/</code>. If this is a new link, choose "Create it in the migration".
              </template>
            </p>
            <div class="choice-cards" role="radiogroup" :aria-label="'Migration choice for connection ' + (i + 1)">
              <label class="choice-card" :class="{ active: r.create === true }">
                <input type="radio" :name="'create-' + i" :value="true" v-model="r.create" required />
                <div>
                  <strong>Create it in the migration</strong>
                  <span v-if="r.kind === 'belongsToMany'">Adds <code>{{ storageName(r) }}</code> to the generated migration. You can run it after creating the files.</span>
                  <span v-else>Adds a nullable{{ r.kind === 'hasOne' ? ' unique' : '' }} <code>{{ storageName(r) }}</code> column to <code>{{ targetTable(r) }}</code> in the migration. Reversing it drops that column and its data.</span>
                </div>
              </label>
              <label class="choice-card" :class="{ active: r.create === false }">
                <input type="radio" :name="'create-' + i" :value="false" v-model="r.create" required />
                <div>
                  <strong>Already exists, reuse it</strong>
                  <span v-if="r.kind === 'belongsToMany'">Skips creating a table. Pick this only if <code>{{ storageName(r) }}</code> already exists in your database or another migration.</span>
                  <span v-else>Skips altering <code>{{ targetTable(r) }}</code>. Pick this only if <code>{{ storageName(r) }}</code> already exists on that table.</span>
                </div>
              </label>
            </div>
          </div>

          <label v-if="r.kind === 'belongsTo'" class="block mt-3">
            <input type="checkbox" v-model="r.nullable" /> Allow saving {{ draft.name }} without choosing a {{ r.target }} (makes <code>{{ storageName(r) }}</code> optional)
          </label>
        </template>

        <p v-if="duplicate(r)" role="alert" class="warning">You already added {{ storageName(r) }} in Fields (step 2). Remove that field in step 2 or remove this connection so it is not created twice.</p>

        <div v-if="draft.resource" class="filament">
          <label v-if="r.kind === 'hasOne' || r.kind === 'hasMany'" class="block">
            <input type="checkbox" v-model="r.edit" @change="r.title = ''" />
            Edit {{ r.target }} inside this form {{ r.kind === 'hasMany' ? 'using repeatable rows' : 'in its own section' }}
          </label>
          <template v-if="r.kind !== 'hasMany' || r.edit">
            <label class="block mt-3">
              {{ r.edit ? 'Which text field on ' + r.target + ' should users edit?' : 'Which ' + r.target + ' column should users see instead of a numeric ID?' }}
              <input v-model.trim="r.title" :list="'columns-' + i" :required="r.edit" pattern="[a-zA-Z][a-zA-Z0-9_]*" :placeholder="r.edit ? 'Choose a text field' : 'Leave blank to show the numeric ID'" />
              <datalist :id="'columns-' + i"><option v-for="c in r.columns" :key="c" :value="c"></option></datalist>
            </label>
            <p v-if="!r.edit" class="hint-tight">Without a display column, Filament shows raw database IDs like <code>1</code> and <code>2</code>. Pick a readable column so users recognize each {{ r.target }}.</p>
            <div class="suggestions" v-if="r.columns.length">
              <span>Suggested from {{ r.target }}:</span>
              <button v-for="c in r.columns.slice(0, 5)" type="button" :key="c" :aria-pressed="r.title === c" @click="r.title = c">{{ c }}</button>
              <button v-if="!r.edit && r.title" type="button" class="clear-btn" @click="r.title = ''">Use ID</button>
            </div>
            <p v-if="r.edit" class="hint-tight">Use one fillable text field on {{ r.target }}. Other required fields on {{ r.target }} need defaults. Repeatable rows disable deletion for safety.</p>
          </template>
        </div>

        <details v-if="!draft.existing" class="advanced">
          <summary>Advanced · Laravel method name &amp; code preview (auto: <code>{{ methodName(r) }}()</code>)</summary>
          <div class="code-preview">
            <span>Generated method: <code>public function {{ methodName(r) }}(): {{ ucfirst(r.kind) }}</code></span>
            <span>Use in PHP: <code>${{ camel(draft.name) }}-&gt;{{ methodName(r) }}</code></span>
          </div>
          <div class="options">
            <label>Method name (optional override)
              <input v-model.trim="r.method" pattern="[a-zA-Z][a-zA-Z0-9_]*" :placeholder="'Automatic: ' + autoMethod(r)" />
            </label>
            <label v-if="r.kind !== 'belongsToMany'">Foreign key column (optional override)
              <input v-model.trim="r.key" pattern="[a-z][a-z0-9_]*" :placeholder="'Automatic: ' + foreignKey(r)" />
            </label>
          </div>
          <p class="hint-tight">Leave blank to follow standard Laravel naming conventions. Rename the method only if you need two separate links to {{ r.target }} (for example, <code>winner</code> and <code>loser</code>).</p>
        </details>
      </template>
    </article>

    <p v-if="draft.relationships.length" class="hint">Preview PHP shows the exact files before you create them. Studio only adds methods to new models and leaves existing models unchanged.</p>
  </div>
</template>

<script>
export default {
  props: {
    draft: { type: Object, required: true },
    models: { type: Array, required: true },
    methods: { type: Array, default: () => [] },
    tables: { type: Object, default: () => ({}) },
    migrations: { type: Array, default: () => [] }
  },
  emits: ["inspect"],
  data() {
    return {
      choices: {
        belongsTo: { name: "Many to one", ratio: "Many → One", example: "Post → Author", why: "A post has one author. The same author can write many posts.", ui: "Users pick one record from a searchable dropdown." },
        hasMany: { name: "One to many", ratio: "One → Many", example: "Author → Post", why: "An author writes many posts. Each post has just one author.", ui: "Shows how many linked records exist. Optionally edit them in repeatable rows." },
        hasOne: { name: "One to one", ratio: "One → One", example: "User → Profile", why: "Each user has at most one profile. Nobody shares a profile.", ui: "Shows one linked value in the table. Optionally edit it in its own form section." },
        belongsToMany: { name: "Many to many", ratio: "Many ↔ Many", example: "Post ↔ Tag", why: "One post can have many tags. The same tag can appear on many posts.", ui: "Users pick multiple records. Removing a tag unlinks it without deleting the record." }
      }
    };
  },
  computed: {
    canAdd() { return this.draft.name && this.models.length && (!this.draft.existing || this.methods.length); }
  },
  methods: {
    blank() {
      return { kind: "", target: "", forward: "", reverse: "", method: "", key: "", title: "", nullable: false, create: false, edit: false, columns: [] };
    },
    useMethod(r) {
      const { method, kind } = this.methods.find(m => m.method === r.method);
      Object.assign(r, this.blank(), { method, kind });
    },
    changeTarget(r) {
      const { target, method, kind } = r;
      Object.assign(r, this.blank(), { target }, this.draft.existing ? { method, kind } : {});
      if (this.draft.resource) this.$emit("inspect", r);
    },
    choose(r) {
      if (!r.forward || !r.reverse) return;
      const kind = r.forward === "one"
        ? (r.reverse === "one" ? "hasOne" : "belongsTo")
        : (r.reverse === "one" ? "hasMany" : "belongsToMany");
      const pivot = [this.snake(this.draft.name), this.snake(r.target)].sort().join("_");
      const defaultCreate = kind === "belongsTo" ? false : (kind === "belongsToMany" ? !this.migrations.includes(pivot) : "");
      Object.assign(r, { kind, create: defaultCreate, nullable: false, edit: false, title: "", key: "", method: "" });
    },
    explain(r) {
      const a = this.draft.name, b = r.target;
      return {
        belongsTo: "Each " + a + " links to one " + b + ". Multiple " + a + " records can share the same " + b + ".",
        hasMany: "One " + a + " can have multiple " + b + " records. Each " + b + " links back to only one " + a + ".",
        hasOne: "Each " + a + " links to at most one " + b + ", and each " + b + " belongs to only one " + a + ".",
        belongsToMany: "One " + a + " can link to multiple " + b + " records, and one " + b + " can appear in multiple " + a + " records."
      }[r.kind];
    },
    snake(name) {
      return (name || "").split("\\").pop().replace(/([A-Z])/g, "_$1").replace(/^_/, "").toLowerCase();
    },
    camel(name) {
      const s = this.snake(name);
      return s.replace(/_([a-z])/g, (_, c) => c.toUpperCase()) || "record";
    },
    plural(word) {
      if (!word) return "records";
      if (/[^aeiou]y$/i.test(word)) return word.slice(0, -1) + "ies";
      if (/(s|x|z|ch|sh)$/i.test(word)) return word + "es";
      return word + "s";
    },
    ucfirst(word) {
      return word ? word[0].toUpperCase() + word.slice(1) : "";
    },
    humanLabel(name) {
      return (name || "").replace(/_/g, " ").replace(/([a-z])([A-Z])/g, "$1 $2").replace(/^./, c => c.toUpperCase());
    },
    localTable() {
      return this.tables[this.draft.name] || this.plural(this.snake(this.draft.name || "record"));
    },
    targetTable(r) {
      return this.tables[r.target] || this.plural(this.snake(r.target || "related"));
    },
    autoMethod(r) {
      const many = r.kind === "hasMany" || r.kind === "belongsToMany";
      const base = many ? this.plural(this.snake(r.target)) : this.snake(r.target);
      return base.replace(/_([a-z])/g, (_, c) => c.toUpperCase());
    },
    methodName(r) {
      return r.method || this.autoMethod(r) || "related";
    },
    foreignKey(r) {
      const owner = r.kind === "belongsTo" ? r.method || r.target : this.draft.name;
      return this.snake(owner || "model") + "_id";
    },
    storageName(r) {
      if (r.kind === "belongsToMany") return [this.snake(this.draft.name), this.snake(r.target)].sort().join("_");
      return r.key || this.foreignKey(r);
    },
    pivotExists(r) {
      return this.migrations.includes(this.storageName(r));
    },
    duplicate(r) {
      return !this.draft.existing && r.kind === "belongsTo" && this.draft.fields.some(f => f.name === this.storageName(r));
    },
    sampleValue(r, n) {
      return r.title ? r.title + " #" + n : r.target + " #" + n;
    },
    storage(r) {
      const key = this.storageName(r);
      if (r.kind === "belongsToMany") return "Each row in " + key + " pairs one " + this.draft.name + " ID with one " + r.target + " ID. Laravel calls this a pivot table.";
      if (r.kind === "belongsTo") return "Studio adds " + key + " to " + this.localTable() + " automatically. Skip adding " + key + " in step 2.";
      return this.targetTable(r) + " stores the " + this.draft.name + " ID in " + key + ". " + (r.kind === "hasOne" ? "The column is unique so only one row can match." : "Multiple rows can point to the same " + this.draft.name + ".");
    }
  }
};
</script>

<style scoped>
h2 { font-size:17px; }
.row, .options, .diagram, .suggestions, .answer-head, .code-preview { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
.row, .answer-head { justify-content:space-between; }
button, select, input:not([type=checkbox]):not([type=radio]) { background:var(--panel); border:1px solid var(--line); border-radius:7px; padding:7px 10px; font-size:14px; }
button:hover, button[aria-pressed=true], summary, code { color:var(--accent); }
button:focus-visible, select:focus-visible, input:focus-visible, summary:focus-visible { outline:2px solid var(--accent); outline-offset:2px; }
.add { background:#205cca; border-color:#205cca; color:white; }
.add:hover { color:white; background:#194ea8; }
button:disabled { opacity:.5; }
.hint, .guide, .suggestions { color:var(--muted); font-size:13px; margin-top:10px; }
.hint-tight { color:var(--muted); font-size:12.5px; margin-top:6px; line-height:1.45; }
summary { cursor:pointer; margin-top:12px; font-weight:500; }
.examples { display:grid; grid-template-columns:repeat(auto-fit, minmax(190px, 1fr)); gap:12px; margin:12px 0; }
.examples strong { color:var(--accent); }
article, .examples > div { border:1px solid var(--line); padding:16px; border-radius:10px; }
article, .options, .answer, .db-choice, .filament, .advanced { margin-top:14px; }
.card-head { padding-bottom:10px; border-bottom:1px solid var(--line); }
.options label { flex:1 1 240px; }
input:not([type=checkbox]):not([type=radio]), select { display:block; width:100%; margin-top:5px; }
select { padding-right:30px; }
input[type=checkbox], input[type=radio] { margin-right:6px; color:#2563eb; }
input[type=checkbox] { border-radius:4px; }

.answer { padding:14px 16px; border-radius:10px; background:color-mix(in srgb, var(--accent) 6%, var(--panel)); border:1px solid color-mix(in srgb, var(--accent) 30%, var(--line)); }
.diagram { color:var(--accent); font-size:15px; }
.diagram span { font-size:13px; color:var(--muted); }
.kind-badge { font-size:12.5px; font-weight:600; padding:3px 9px; border-radius:6px; background:var(--panel); border:1px solid var(--line); }
.explain { margin-top:8px; line-height:1.45; }

.visual-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(270px, 1fr)); gap:12px; margin-top:12px; }
.visual-grid.single { grid-template-columns:1fr; }
.visual-box { background:var(--panel); border:1px solid var(--line); border-radius:8px; padding:12px; }
.box-title { font-size:12px; font-weight:600; color:var(--muted); margin-bottom:9px; }
.box-caption { font-size:12px; color:var(--muted); margin-top:9px; line-height:1.45; }

.schema-flow { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
.db-table { border:1px solid var(--line); border-radius:6px; min-width:105px; flex:1 1 105px; overflow:hidden; font-size:12px; }
.db-pivot { border-color:var(--accent); }
.db-name { background:color-mix(in srgb, var(--line) 45%, var(--panel)); padding:4px 8px; font-weight:600; font-family:ui-monospace, SFMono-Regular, Consolas, monospace; display:flex; justify-content:space-between; align-items:center; gap:6px; }
.db-pivot .db-name { background:color-mix(in srgb, var(--accent) 14%, var(--panel)); color:var(--accent); }
.db-col { padding:3px 8px; border-top:1px solid var(--line); font-family:ui-monospace, SFMono-Regular, Consolas, monospace; display:flex; justify-content:space-between; align-items:center; gap:6px; }
.db-key { font-weight:600; color:var(--accent); }
.tag { font-size:10.5px; font-family:inherit; padding:1px 5px; border-radius:4px; border:1px solid var(--line); background:var(--panel); color:var(--muted); font-weight:600; }
.arrow { color:var(--muted); font-weight:700; }

.ui-mock { font-size:12.5px; }
.mock-label { font-weight:600; margin-bottom:5px; }
.req { color:#dc2626; }
.dark .req { color:#f87171; }
.opt { color:var(--muted); font-weight:400; font-size:12px; }
.mock-input { border:1px solid var(--line); border-radius:6px; padding:6px 8px; background:var(--panel); min-height:34px; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
.select-mock { justify-content:space-between; }
.chip { font-size:12px; padding:2px 7px; border-radius:5px; background:color-mix(in srgb, var(--accent) 14%, var(--panel)); color:var(--accent); border:1px solid color-mix(in srgb, var(--accent) 35%, var(--line)); }
.mock-table { margin-top:8px; padding-top:8px; border-top:1px dashed var(--line); font-size:12px; color:var(--muted); }

.step-label { font-weight:600; margin-bottom:6px; }
.detect-note { font-size:12.5px; color:var(--muted); margin-bottom:8px; }
.detect-note.found { color:var(--accent); }
.choice-cards { display:grid; grid-template-columns:repeat(auto-fit, minmax(240px, 1fr)); gap:10px; }
.choice-card { display:flex; align-items:flex-start; gap:8px; padding:11px 12px; border:1px solid var(--line); border-radius:8px; cursor:pointer; background:var(--panel); }
.choice-card:hover, .choice-card.active { border-color:var(--accent); background:color-mix(in srgb, var(--accent) 6%, var(--panel)); }
.choice-card input[type=radio] { margin-top:3px; flex-shrink:0; }
.choice-card strong { display:block; font-size:13.5px; margin-bottom:3px; }
.choice-card span { display:block; font-size:12.5px; color:var(--muted); line-height:1.4; }

.suggestions button { padding:4px 9px; font-size:13px; }
.clear-btn { color:var(--muted); }

.code-preview { margin-top:10px; padding:9px 11px; border-radius:7px; border:1px solid var(--line); font-size:12.5px; color:var(--muted); justify-content:space-between; }

.warning { margin-top:10px; color:#92400e; background:#fef3c7; border:1px solid #f59e0b; border-radius:7px; padding:10px 12px; font-size:13px; }
.dark .warning { color:#fde68a; background:#451a03; border-color:#b45309; }
</style>
