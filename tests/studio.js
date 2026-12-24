// Run with node tests/studio.js <path to a Laravel 13 + Filament 5 vendor directory>.
const fs = require("node:fs");
const path = require("node:path");
const assert = require("node:assert/strict");
const { execFileSync } = require("node:child_process");
const { createFiles, checkTargets, migrationArgs } = require("../src/main/studio");
const root = fs.mkdtempSync(path.join(require("node:os").tmpdir(), "kit-studio-"));
const vendor = path.resolve(process.argv[2]);
const php = (args, input) => execFileSync("php", args, { cwd: root, input, encoding: "utf8", stdio: "pipe" });
const run = request => JSON.parse(php([path.resolve(__dirname, "../src/main/studio.php")], JSON.stringify(request)));
try {
  for (const dir of ["app/Models","bootstrap/cache","storage/framework/views","vendor/composer","database/migrations","config"]) fs.mkdirSync(path.join(root, dir), {recursive:true});
  const put = (file, body) => fs.writeFileSync(path.join(root, file), body);
  fs.copyFileSync(path.join(vendor, "composer/installed.json"), path.join(root, "vendor/composer/installed.json"));
  put("composer.json", JSON.stringify({autoload:{"psr-4":{"Fixture\\":"app/"}}}));
  put("vendor/autoload.php", "<?php $loader = require " + JSON.stringify(vendor.replaceAll("\\","/") + "/autoload.php").replaceAll("$","\\$") + "; $loader->addPsr4('Fixture\\\\',getcwd().'/app');");
  put("bootstrap/app.php", `<?php
class TestPanel extends \\Filament\\PanelProvider {
    public function panel(\\Filament\\Panel $panel): \\Filament\\Panel {
        return $panel->default()->id('admin')->path('admin')->discoverResources(in: app_path('Filament/Resources'), for: 'Fixture\\\\Filament\\\\Resources');
    }
}
return \\Illuminate\\Foundation\\Application::configure(basePath: getcwd())->withExceptions()->withProviders([TestPanel::class])->create();
`);
  put("app/Models/Category.php", "<?php namespace Fixture\\Models; class Category extends \\Illuminate\\Database\\Eloquent\\Model { protected $fillable=['title','secret']; protected $hidden=['secret']; public function products(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany { return $this->hasMany(Product::class); } }");
  const info = run({});
  assert.deepEqual(info.models, ["Category"]);
  assert.equal(info.tables.Category, "categories");
  assert.deepEqual(info.migrations, []);
  assert.deepEqual(info.relationships.Category, [{method:"products",kind:"hasMany"}]);
  assert.deepEqual(run({inspect:"Category"}), [{name:"title",type:"string"}]);
  assert.equal(info.panels[0]?.id, "admin");
  assert.match(info.icons["o-trophy"], /^data:image\/svg\+xml;base64,/);
  const fields = ["string","decimal","boolean","foreignId"].map((type,i)=>({type,name:["sku","price","active","category_id"][i],target:"Category",nullable:false,unique:i===0}));
  fields[1].default = "0.00";
  fields[2].default = "0";
  Object.assign(fields[0], {label:"Stock code", wide:true, search:false});
  fields[1].sort = false;
  fields[2].inTable = false;
  const draft = {existing:false,name:"Product",fields,resource:true,soft:true,panel:0,path:info.panels[0].path,group:"Shop's",view:true,title:"sku"};
  assert.throws(() => run({draft:{...draft, name:"Match"}}), /reserved.*WrestlingMatch/);
  const wrestling = run({draft:{...draft, name:"WrestlingMatch"}});
  assert.match(wrestling["app/Models/WrestlingMatch.php"], /class WrestlingMatch extends/);
  assert.ok(wrestling["app/Filament/Resources/WrestlingMatches/WrestlingMatchResource.php"]);
  for (const invalid of [{name:"../Product"},{fields:[fields[0],fields[0]]},{fields:[{...fields[0],type:"bad"}]}]) assert.throws(()=>run({draft:{...draft,...invalid}}));
  fields[0].section = {name:"Item's details",icon:"o-cube",collapsible:true};
  fields[2].section = {name:"Availability"};
  assert.throws(() => run({draft:{...draft, icon:"not-an-icon"}}), /available outline icon/);
  const files = run({draft:{...draft, icon:"o-trophy", navigationLabel:"Shop items", sort:3}});
  assert.equal(Object.keys(run({draft:{...draft,resource:false}})).length,2);
  assert.equal(Object.keys(files).length,4);
  assert.match(files["app/Models/Product.php"], /belongsTo/);
  const resource = files["app/Filament/Resources/Products/ProductResource.php"];
  assert.ok(resource.includes("Heroicon::OutlinedCube)") && resource.includes("->collapsible()"));
  assert.equal(resource.split("Section::make(").length, 3);
  assert.ok(resource.indexOf("TextInput::make('price')") < resource.indexOf("Section::make('Availability')"));
  assert.ok(resource.includes("->label('Stock code')->columnSpanFull()"));
  assert.ok(resource.includes("TextColumn::make('sku')->label('Stock code')->sortable(),"));
  assert.ok(resource.includes("TextColumn::make('price'),"));
  assert.ok(!resource.includes("IconColumn::make('active')"));
  assert.match(Object.values(files)[1], /constrained\('categories'\)/);
  assert.throws(()=>checkTargets(root, {"app/../escape.php":""}));
  for (const target of createFiles(root, files)) php(["-l",target]);
  assert.throws(()=>createFiles(root,files));
  assert.throws(()=>run({draft}));
  const fresh = run({});
  assert.ok(fresh.panels[0].groups.includes("Shop's"));
  assert.ok(fresh.resources.some(r=>r.endsWith("ProductResource")));
  assert.ok(fresh.migrations.includes("products"));
  assert.equal(fresh.tables.Product, "products");
  const pages = run({draft:{...draft,name:"Category",existing:true,fields:[{...fields[0],name:"title"}],title:"title",separate:true,
    relationships:[{method:"products",target:"Product",kind:"hasMany",key:"",title:""}]}});
  assert.equal(Object.keys(pages).length,5);
  assert.ok(pages["app/Filament/Resources/Categories/CategoryResource.php"].includes("->counts('products')"));
  for (const target of createFiles(root, pages)) php(["-l",target]);
  assert.ok(run({}).resources.some(r=>r.endsWith("CategoryResource")));
  const relation = {target:"Category", title:"title", key:"", method:"", kind:"belongsTo"};
  const album = {...draft, name:"Album", fields:[fields[0]], relationships:[
    relation,
    {...relation,kind:"hasOne",method:"cover",key:"cover_album_id",create:true,edit:true},
    {...relation,kind:"hasMany",create:true,edit:true},
    {...relation,kind:"belongsToMany",method:"tags",create:true}
  ]};
  assert.throws(()=>run({draft:{...album,relationships:[relation,relation]}}));
  assert.throws(()=>run({draft:{...album,relationships:[{...relation,title:"secret"}]}}));
  const linked = run({draft:album});
  const ui = linked["app/Filament/Resources/Albums/AlbumResource.php"];
  assert.ok(ui.includes("Select::make('category_id')->relationship('category', 'title')"));
  assert.ok(ui.includes("Section::make('cover')->relationship('cover')"));
  assert.ok(ui.includes("Repeater::make('categories')->relationship()"));
  assert.ok(ui.includes("multiple()->relationship('tags', 'title')"));
  for (const target of createFiles(root,linked)) php(["-l",target]);
  const reuse = run({inspect:"Album"});
  assert.ok(reuse.some(f=>f.name==="category_id"));
  const verify = php(["-r", `
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    $resource = Fixture\\Filament\\Resources\\Products\\ProductResource::class;
    if ($resource::getNavigationLabel() !== 'Shop items' || $resource::getNavigationSort() !== 3 ||
        $resource::getNavigationIcon() !== Filament\\Support\\Icons\\Heroicon::OutlinedTrophy) exit(6);
    $form = $resource::form(Filament\\Schemas\\Schema::make());
    if (count($form->getComponents()) !== 2 || !$form->getComponents()[0]->isCollapsible()) exit(7);
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
    app('db')->purge('sqlite');
    Illuminate\\Support\\Facades\\Schema::clearResolvedInstances();
    $schema = Illuminate\\Support\\Facades\\Schema::class;
    $schema::create('categories', function($t){$t->id();});
    $migration = require glob('database/migrations/*_create_products_table.php')[0];
    $migration->up();
    if (!$schema::hasColumns('products',['sku','category_id','price','active','deleted_at'])) exit(1);
    $model = new Fixture\\Models\\Product();
    if ($model->category()->getRelated()->getTable() !== 'categories') exit(2);
    $migration->down();
    if ($schema::hasTable('products')) exit(3);
    $links = require glob('database/migrations/*_create_albums_table.php')[0];
    $links->up();
    $db = app('db');
    $db->table('categories')->insert([['id'=>1],['id'=>2]]);
    $record = Fixture\\Models\\Album::create(['sku'=>'abc','category_id'=>1]);
    $db->table('categories')->update(['album_id'=>$record->id]);
    $db->table('categories')->where('id',1)->update(['cover_album_id'=>$record->id]);
    $record->tags()->attach([1,2]);
    if ($record->category->id !== 1 || $record->cover->id !== 1 || $record->categories->count() !== 2 || $record->tags->count() !== 2) exit(4);
    $links->down();
    if ($schema::hasTable('album_category') || $schema::hasColumn('categories','album_id') || $schema::hasColumn('categories','cover_album_id')) exit(5);
    echo 'ok';
`]);
  assert.equal(verify.trim(), "ok");
  const migration = Object.keys(files).find(file => file.startsWith("database/migrations/"));
  assert.throws(() => migrationArgs(root, migration, "changed"), /changed/);
  assert.throws(() => migrationArgs(root, "app/Models/Product.php", files["app/Models/Product.php"]));
  put("database/test.sqlite", "");
  put("artisan", `<?php
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $kernel = $app->make(Illuminate\\Contracts\\Console\\Kernel::class);
    $kernel->bootstrap();
    config(['app.env'=>'testing','database.default'=>'sqlite','database.connections.sqlite'=>['driver'=>'sqlite','database'=>getcwd().'/database/test.sqlite']]);
    $app['env'] = 'testing';
    app('db')->purge('sqlite');
    exit($kernel->handle(new Symfony\\Component\\Console\\Input\\ArgvInput()));
  `);
  const args = migrationArgs(root, migration, files[migration]);
  assert.ok(!args.includes("--force"));
  php(args);
  const applied = php(["-r", "echo (new PDO('sqlite:database/test.sqlite'))->query('SELECT migration FROM migrations')->fetchColumn();"]);
  assert.equal(applied, path.basename(migration, ".php"));
  assert.equal(php(["-r", "echo (new PDO('sqlite:database/test.sqlite'))->query('SELECT COUNT(*) FROM migrations')->fetchColumn();"]), "1");
  console.log("Studio passed",info.laravel,info.filament);
} catch (e) {
  console.error(e.stderr || e);
  throw e;
} finally {
  fs.rmSync(root, {recursive:true, force:true});
}
