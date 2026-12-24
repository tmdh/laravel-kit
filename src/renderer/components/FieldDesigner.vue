<template>
  <div class="designer">
    <div class="palette">
      <button v-for="type in available" :key="type" type="button" draggable="true"
        @dragstart="start($event, type)" @dragend="clear" @click="insert(type, fields.length)">
        <b aria-hidden="true">+</b> {{ names[type] }}
      </button>
    </div>
    <div class="workspace">
      <div class="canvas" @dragover.prevent @drop.prevent="drop(fields.length)">
        <div class="meta"><span>LIVE PREVIEW</span><span>{{ layout === 'Form' ? 'Drag to reorder' : 'Sample data' }}</span></div>
        <div class="paper">
          <small v-if="draft.group">{{ draft.group }} /</small>
          <h3>{{ layout === 'Form' ? 'Create ' : '' }}{{ draft.name || 'Record' }}</h3>
          <div v-if="layout === 'Form'">
            <div v-for="block in blocks" :key="block.start" class="grid-form" :class="{ grouped: block.section }">
              <div v-if="block.section" class="section-heading wide">
                <img v-if="block.section.icon" :src="icons[block.section.icon]" alt="" />
                <button type="button" @click="selected = block.start">{{ block.section.name || 'Untitled section' }}</button>
                <button v-if="block.section.collapsible" type="button" class="ml-auto" :aria-expanded="!block.section.closed" @click="block.section.closed = !block.section.closed">{{ block.section.closed ? 'Expand' : 'Collapse' }}</button>
              </div>
              <template v-if="!block.section?.closed">
                <button v-for="{f,i} in block.items" :key="i" type="button" class="tile" :class="{ wide:f.wide, over:over === i }"
                  :aria-pressed="i === index" draggable="true" @click="selected = i" @dragstart="start($event, i)" @dragend="clear"
                  @dragover.prevent.stop="over = i" @drop.prevent.stop="drop(i)">
                  <span class="caption"><span>{{ label(f) }}<b v-if="!f.nullable && f.type !== 'boolean'"> *</b></span><span aria-hidden="true">⠿</span></span>
                  <span v-if="f.type === 'boolean'" class="toggle" :class="{ on:f.default === '1' }"></span>
                  <span v-else class="mock" :class="{ tall:f.type === 'text' }">{{ f.default || hint(f) }}</span>
                </button>
              </template>
            </div>
          </div>
          <div v-else class="data">
            <table>
              <thead><tr>
                <th v-for="f in columns" :key="fields.indexOf(f)">
                  <button type="button" :aria-pressed="f === field" @click="selected = fields.indexOf(f)">{{ label(f) }} {{ f.sort ? '↕' : '' }}</button>
                </th>
                <th v-if="!columns.length">ID</th>
              </tr></thead>
              <tbody>
                <tr v-for="row in 3" :key="row">
                  <td v-for="f in columns" :key="fields.indexOf(f)">
                    <span v-if="f.type === 'boolean'" :class="row === 2 ? 'off' : 'yes'">{{ row === 2 ? '✕' : '✓' }}</span>
                    <span v-else>{{ sample(f, row) }}</span>
                  </td>
                  <td v-if="!columns.length">{{ row }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="!fields.length" class="empty">Click a field type above or drop one here.</p>
          <div v-if="layout === 'Form'" aria-hidden="true" class="actions"><span>Create</span> Cancel</div>
        </div>
        <p class="note">Approximate Filament layout · {{ layout === 'Form' ? 'Select a field to edit its properties.' : 'Select a header or use the field selector to edit hidden columns.' }}</p>
      </div>
      <aside v-if="field">
        <div class="flex items-center gap-1">
          <select aria-label="Selected field" v-model="selected" class="flex-1 min-w-0">
            <option v-for="(f,i) in fields" :key="i" :value="i">{{ i+1 }} · {{ label(f) }}</option>
          </select>
          <button type="button" aria-label="Move earlier" :disabled="index === 0" @click="move(index,index-1)">↑</button>
          <button type="button" aria-label="Move later" :disabled="index === fields.length-1" @click="move(index,index+1)">↓</button>
        </div>
        <label>Column name<input v-model.trim="field.name" placeholder="name" required pattern="[a-z][a-z0-9_]{0,62}" /></label>
        <label>Display label<input v-model="field.label" placeholder="Automatic" /></label>
        <label>Type<select v-model="field.type" @change="field.default = ''; field.search = field.type === 'string'">
          <option v-for="type in available" :key="type" :value="type">{{ names[type] }} · {{ type }}</option>
        </select></label>
        <label v-if="field.type === 'foreignId'">Related model<select v-model="field.target" required>
          <option value="" disabled>Choose model</option><option v-for="m in models" :key="m">{{ m }}</option>
        </select></label>
        <label v-if="!draft.existing && ['string','integer','decimal','boolean'].includes(field.type)">Default<input v-model="field.default" :placeholder="field.type === 'boolean' ? '0 or 1' : 'Optional'" /></label>
        <div class="checks">
          <label><input type="checkbox" v-model="field.nullable" /> Nullable</label>
          <label><input type="checkbox" v-model="field.unique" /> Unique</label>
          <label><input type="checkbox" v-model="field.wide" /> Full width</label>
          <template v-if="field.type !== 'json'">
            <label><input type="checkbox" v-model="field.inTable" /> In table</label>
            <label v-if="field.inTable"><input type="checkbox" v-model="field.sort" /> Sortable</label>
            <label v-if="field.inTable && ['string','text'].includes(field.type)"><input type="checkbox" v-model="field.search" /> Searchable</label>
          </template>
        </div>
        <div v-if="layout === 'Form'" class="section-controls">
          <button v-if="!field.section" type="button" @click="field.section = {name:'',icon:'',collapsible:false}">+ Start section here</button>
          <template v-else>
            <label>Section title<input v-model="field.section.name" required placeholder="e.g. Match details" /></label>
            <icon-picker v-if="icons" :icons="icons" v-model="field.section.icon" />
            <label class="block my-2"><input type="checkbox" v-model="field.section.collapsible" @change="field.section.closed = false" /> Allow collapsing</label>
            <button type="button" @click="field.section = null">Remove heading</button>
          </template>
          <p class="note mt-2">A section groups this field and the fields below it until the next heading. The heading moves with this field.</p>
        </div>
        <button type="button" class="remove" @click="fields.splice(index,1); selected = index">Remove field</button>
      </aside>
    </div>
  </div>
</template>

<script>
import IconPicker from "@/components/IconPicker.vue";
export default {
  components: { IconPicker },
  props: ["draft","models","types","layout","icons"],
  emits: ["add"],
  data() {
    return {
      selected: 0, dragging: null, over: null,
      names: {string:"Text",text:"Text area",integer:"Integer",decimal:"Decimal",boolean:"Toggle",date:"Date",dateTime:"Date & time",json:"Key-value",foreignId:"Belongs to"}
    };
  },
  computed: {
    fields() { return this.draft.fields; },
    blocks() {
      const blocks = [];
      this.fields.forEach((field, i) => {
        if (!i || field.section) blocks.push({ start:i, section:field.section, items:[] });
        blocks[blocks.length-1].items.push({ f:field, i });
      });
      return blocks;
    },
    available() { return !this.draft.existing && this.models.length ? [...this.types,"foreignId"] : this.types; },
    index() { return Math.max(0, Math.min(this.selected, this.fields.length-1)); },
    field() { return this.fields[this.index]; },
    columns() { return this.fields.filter(f => f.inTable && f.type !== "json"); }
  },
  methods: {
    label(f) { return f.label || f.name.replace(/_/g," ").replace(/^./,c=>c.toUpperCase()) || this.names[f.type]; },
    hint(f) {
      return {integer:"0",decimal:"0.00",date:"dd / mm / yyyy",dateTime:"dd / mm / yyyy   --:--",json:"Key    |    Value",foreignId:"Select " + (f.target || "record") + " ▾"}[f.type] || " ";
    },
    sample(f, n) {
      return {integer:n * 4,decimal:["24.00","17.50","32.80"][n-1],date:"2026-02-0"+n,dateTime:"2026-02-0"+n+" 09:00",foreignId:n}[f.type] || this.label(f)+" "+n;
    },
    move(from,to) {
      const [item] = this.fields.splice(from,1);
      this.fields.splice(to,0,item);
      this.selected = Math.min(to,this.fields.length-1);
    },
    insert(type,to) {
      this.$emit("add","",type);
      this.move(this.fields.length-1,to);
    },
    start(event,source) {
      this.dragging = source;
      event.dataTransfer.setData("text/plain",String(source));
    },
    clear() { this.dragging = this.over = null; },
    drop(to) {
      if (typeof this.dragging === "string") this.insert(this.dragging,to);
      else if (this.dragging !== null) this.move(this.dragging,to);
      this.clear();
    }
  }
};
</script>

<style scoped>
.designer { font-size:13px; }
.palette,.checks,.meta,.caption,.actions { display:flex; align-items:center; gap:7px; }
.palette { flex-wrap:wrap; margin-bottom:14px; }
button,select,input:not([type=checkbox]),.mock { background:var(--panel); border:1px solid var(--line); padding:7px 9px; border-radius:7px; font-size:13px; }
button:hover,button[aria-pressed=true] { color:var(--accent); border-color:var(--accent); }
button:disabled { opacity:.45; }
.palette b { color:var(--accent); }
.workspace { display:grid; grid-template-columns:minmax(0,1fr) 255px; border:1px solid var(--line); border-radius:10px; overflow:hidden; }
.canvas { background:radial-gradient(var(--line) 1px,transparent 1px) 0 0/16px 16px; padding:20px; min-width:0; }
.meta,.caption { justify-content:space-between; }
.meta,.note,small { color:var(--muted); font-size:12px; }
.meta span:first-child { font-weight:600; letter-spacing:1.5px; color:var(--accent); }
.paper { background:var(--panel); border:1px solid var(--line); border-radius:12px; margin:16px auto; padding:20px; box-shadow:0 5px 16px #0f172a0d; overflow-wrap:anywhere; }
h3 { font-size:20px; font-weight:650; margin-bottom:14px; }
.grid-form,.checks { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
.tile { border-color:transparent; text-align:left; cursor:grab; }
.tile[aria-pressed=true] { background:color-mix(in srgb,var(--accent) 6%,var(--panel)); }
.tile.over { outline:2px dashed var(--accent); }
.wide { grid-column:1/-1; }
.grouped { padding:10px; border:1px solid var(--line); border-radius:10px; margin:12px 0; }
.section-heading { display:flex; gap:8px; align-items:center; border-bottom:1px solid var(--line); padding-bottom:8px; }
.section-heading img { width:21px; height:21px; }
.dark .section-heading img { filter:invert(1); }
.section-heading button { border:0; font-weight:600; color:var(--accent); overflow-wrap:anywhere; }
.section-controls { padding:12px 0; border-top:1px solid var(--line); }
.section-controls input:not([type=checkbox]) { display:block; width:100%; margin-top:5px; }
.caption { font-weight:600; margin-bottom:6px; }
.caption b,.off { color:#e25555; }
.mock { display:block; color:var(--muted); min-height:35px; }
.tall { height:68px; }
.toggle { display:block; background:#818b9c; border-radius:20px; width:38px; padding:3px; }
.toggle:after { content:""; display:block; background:white; width:16px; height:16px; border-radius:100%; }
.toggle.on,.actions span { background:#b45309; }
.toggle.on:after { margin-left:auto; }
.actions { gap:20px; margin-top:18px; }
.actions span { color:white; padding:7px 14px; border-radius:7px; font-weight:600; }
.data { overflow:auto; }
table { width:100%; white-space:nowrap; text-align:left; }
th,td { padding:9px; border-bottom:1px solid var(--line); }
th button { border-color:transparent; }
.yes { color:#059669; }
aside { border-left:1px solid var(--line); padding:16px; }
aside>label { display:block; margin-top:10px; font-weight:500; }
aside>label input,aside>label select { display:block; width:100%; margin-top:4px; font-weight:400; }
select { padding-right:28px; }
.checks { margin:15px 0; font-size:12px; }
input[type=checkbox] { border-radius:4px; color:#2563eb; }
.remove { color:var(--muted); width:100%; }
.empty { border:1px dashed var(--line); padding:20px; }
@media(max-width:920px) { .workspace { grid-template-columns:1fr; } aside { border:0; border-top:1px solid var(--line); } }
@media(max-width:640px) { .grid-form { grid-template-columns:1fr; } }
</style>
