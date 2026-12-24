<template>
  <details class="picker" ref="picker" @toggle="query = ''">
    <summary>
      <img v-if="modelValue" :src="icons[modelValue]" alt="" />
      {{ modelValue ? title(modelValue) : 'Choose icon' }} ▾
    </summary>
    <div class="menu">
      <div class="flex gap-2">
        <input type="search" v-model="query" placeholder="Search icons" aria-label="Search icons" @keydown.enter.prevent />
        <button type="button" @click="select('')">None</button>
      </div>
      <div class="gallery">
        <button v-for="key in matches" type="button" :key="key" :aria-label="title(key)" :title="title(key)"
          :aria-pressed="key === modelValue" @click="select(key)">
          <img :src="icons[key]" alt="" loading="lazy" />
        </button>
      </div>
      <p v-if="!matches.length">No matching icons</p>
    </div>
  </details>
</template>
<script>
export default {
  props: ["icons", "modelValue"],
  emits: ["update:modelValue"],
  data() { return { query: "" }; },
  computed: {
    matches() {
      return Object.keys(this.icons).filter(key => this.title(key).includes(this.query.toLowerCase().trim().replace(/-/g, " ")));
    }
  },
  methods: {
    title(key) { return key.slice(2).replace(/-/g, " "); },
    select(key) {
      this.$emit("update:modelValue", key);
      this.$refs.picker.open = false;
      this.$refs.picker.querySelector("summary").focus();
    }
  }
};
</script>
<style scoped>
.picker { margin-top:5px; }
summary,button,input,.menu { border:1px solid var(--line); border-radius:7px; background:var(--panel); padding:7px; }
summary { cursor:pointer; display:flex; align-items:center; gap:7px; text-transform:capitalize; }
.menu { margin-top:6px; }
input { width:100%; min-width:0; font-size:13px; }
img { width:20px; height:20px; }
.dark img { filter:invert(1); }
.gallery { display:grid; grid-template-columns:repeat(auto-fill,minmax(35px,1fr)); gap:3px; max-height:186px; overflow:auto; margin-top:7px; }
.gallery button { display:grid; place-items:center; border-color:transparent; }
.gallery button:hover,.gallery button[aria-pressed=true] { border-color:var(--accent); background:color-mix(in srgb,var(--accent) 12%,var(--panel)); }
</style>
