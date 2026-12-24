<?php

use Composer\InstalledVersions;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

function ensureStudio($condition, string $message): void
{
    if (!$condition) {
        throw new InvalidArgumentException($message);
    }
}

function studioIcon(string $name): string
{
    $icon = Heroicon::tryFrom($name);
    ensureStudio($icon && str_starts_with($name, 'o-'), 'Choose an available outline icon.');
    return '\\Filament\\Support\\Icons\\Heroicon::' . $icon->name;
}

function studioInfo($app): array
{
    $version = InstalledVersions::isInstalled('filament/filament')
        ? InstalledVersions::getPrettyVersion('filament/filament') : null;
    $panels = [];
    $resources = [];
    if (preg_match('/^v?[45]\./', $version ?? '') && $app->bound('filament')) {
        foreach (Filament::getPanels() as $panel) {
            $groups = [];
            foreach ($panel->getResources() as $resource) {
                $group = (new ReflectionClass($resource))->getDefaultProperties()['navigationGroup'] ?? null;
                if (is_string($group) && $group !== '') $groups[] = $group;
            }
            foreach ($panel->getResourceDirectories() as $i => $dir) {
                $path = str_replace('\\', '/', $dir);
                $root = str_replace('\\', '/', base_path()) . '/';
                if (str_starts_with($path, $root . 'app/')) {
                    $panels[] = ['id' => $panel->getId(), 'path' => substr($path, strlen($root)),
                        'namespace' => $panel->getResourceNamespaces()[$i], 'groups' => array_values(array_unique($groups))];
                }
            }
            $resources = array_merge($resources, $panel->getResources());
        }
    }
    $models = $relationships = $tables = $migrations = [];
    if (is_dir(app_path('Models'))) {
        foreach (app('files')->allFiles(app_path('Models')) as $file) {
            if ($file->getExtension() !== 'php') continue;
            $name = str_replace('/', '\\', substr($file->getRelativePathname(), 0, -4));
            $class = $app->getNamespace() . 'Models\\' . $name;
            if (!is_subclass_of($class, Model::class)) continue;
            $reflection = new ReflectionClass($class);
            if ($reflection->isAbstract()) continue;
            $models[] = $name;
            try { $tables[$name] = (new $class)->getTable(); } catch (Throwable) {}
            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $return = $method->getReturnType();
                if ($method->isStatic() || $method->getNumberOfRequiredParameters() || !($return instanceof ReflectionNamedType)) continue;
                $type = $return->getName();
                if (in_array($type, [Illuminate\Database\Eloquent\Relations\BelongsTo::class, Illuminate\Database\Eloquent\Relations\HasOne::class,
                    Illuminate\Database\Eloquent\Relations\HasMany::class, Illuminate\Database\Eloquent\Relations\BelongsToMany::class], true)) {
                    $relationships[$name][] = ['method' => $method->name, 'kind' => lcfirst(class_basename($type))];
                }
            }
        }
    }
    foreach (glob(database_path('migrations/*_create_*_table.php')) ?: [] as $file) {
        if (preg_match('/_create_(.+)_table\.php$/', basename($file), $match)) {
            $migrations[] = $match[1];
        }
    }
    return ['laravel' => $app->version(), 'php' => PHP_VERSION, 'filament' => $version,
        'panels' => $panels, 'models' => $models, 'tables' => $tables, 'migrations' => array_values(array_unique($migrations)),
        'relationships' => $relationships, 'resources' => array_values(array_unique($resources))];
}

function studioRelationships(array $data, array $info, string $model, string $table): array
{
    $methods = $inputs = $cells = $up = $down = $keys = $foreign = [];
    $existing = $data['existing'];
    $namespace = app()->getNamespace() . 'Models\\';
    $local = Str::snake(class_basename($model));
    $fields = array_column($data['fields'], 'name');
    foreach ($data['relationships'] ?? [] as $link) {
        $kind = $link['kind'];
        ensureStudio(in_array($kind, ['belongsTo','hasOne','hasMany','belongsToMany'], true), 'Unknown relationship type.');
        ensureStudio(in_array($link['target'], $info['models'], true), 'Choose a related model.');
        $related = $namespace . $link['target'];
        $other = new $related;
        $otherTable = $other->getTable();
        $remote = Str::snake(class_basename($related));
        $many = in_array($kind, ['hasMany','belongsToMany'], true);
        $method = $link['method'] ?: Str::camel($many ? Str::plural($remote) : $remote);
        $key = $link['key'] ?: ($kind === 'belongsTo' ? Str::snake($method) : $local) . '_id';
        $title = $link['title'] ?: 'id';
        foreach ([$method, $key, $title, $otherTable] as $identifier) {
            ensureStudio(is_string($identifier) && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/D', $identifier), 'Use simple relationship, key, table and display column names.');
        }
        ensureStudio(!in_array(strtolower($method), array_map('strtolower', array_keys($methods)), true)
            && !in_array($method, $fields, true) && !method_exists(Model::class, $method), "Conflicting relationship name: $method.");
        ensureStudio(!in_array($title, $other->getHidden(), true) && (!$other->getVisible() || in_array($title, $other->getVisible(), true))
            && !preg_match('/password|secret|token|api_key/i', $title) && !in_array(explode(':', $other->getCasts()[$title] ?? '')[0], ['encrypted','hashed'], true), 'Choose a non-sensitive related column.');
        $type = 'Illuminate\\Database\\Eloquent\\Relations\\' . ucfirst($kind);
        $arguments = "'$key'";
        $create = !empty($link['create']);
        if ($existing) {
            ensureStudio(!$create && method_exists($model, $method), "Define $method() on the existing model first.");
            $reflection = new ReflectionMethod($model, $method);
            $return = $reflection->getReturnType();
            ensureStudio($reflection->isPublic() && !$reflection->isStatic() && !$reflection->getNumberOfRequiredParameters()
                && $return instanceof ReflectionNamedType && $return->getName() === $type, "Expected a public $method() method with return type " . ucfirst($kind) . '.');
            $relation = (new $model)->$method();
            ensureStudio(get_class($relation->getRelated()) === $related, "The target model does not match $method().");
            if ($kind === 'belongsTo') $key = $relation->getForeignKeyName();
        } else {
            ensureStudio($other->getKeyName() === 'id' && $other->getKeyType() === 'int', 'New relationships require an integer id.');
            if ($kind === 'belongsToMany') {
                $parts = [$local, $remote];
                sort($parts);
                $pivot = implode('_', $parts);
                ensureStudio($local !== $remote && !isset($keys[$pivot]), 'Duplicate pivot table.');
                $keys[$pivot] = true;
                $arguments = "'$pivot', '{$local}_id', '{$remote}_id'";
                if ($create) {
                    ensureStudio(!glob(database_path("migrations/*_create_{$pivot}_table.php")), "A migration for $pivot already exists.");
                    $up[] = <<<PHP
        Schema::create('$pivot', function (Blueprint \$table) {
            \$table->foreignId('{$local}_id')->constrained('$table')->cascadeOnDelete();
            \$table->foreignId('{$remote}_id')->constrained('$otherTable')->cascadeOnDelete();
            \$table->primary(['{$local}_id', '{$remote}_id']);
        });
PHP;
                    $down[] = "        Schema::dropIfExists('$pivot');";
                }
            } elseif ($kind !== 'belongsTo') {
                ensureStudio(!isset($keys["$otherTable.$key"]), "Duplicate foreign key $otherTable.$key.");
                $keys["$otherTable.$key"] = true;
                if ($create) {
                    ensureStudio(!in_array($key, ['id','created_at','updated_at','deleted_at'], true), 'Reserved related key.');
                    $unique = $kind === 'hasOne' ? '->unique()' : '';
                    $drop = $unique ? "            \$table->dropUnique(['$key']);\n" : '';
                    $up[] = <<<PHP
        Schema::table('$otherTable', function (Blueprint \$table) {
            \$table->foreignId('$key')->nullable(){$unique}->constrained('$table')->nullOnDelete();
        });
PHP;
                    $down[] = <<<PHP
        Schema::table('$otherTable', function (Blueprint \$table) {
            \$table->dropForeign(['$key']);
{$drop}            \$table->dropColumn('$key');
        });
PHP;
                }
            }
        }
        $methods[$method] = "\n    public function {$method}(): \\{$type}\n    {\n        return \$this->{$kind}(\\{$related}::class, $arguments);\n    }\n";
        if ($kind === 'belongsTo') {
            ensureStudio(preg_match('/^[a-z][a-z0-9_]*$/D', $key) && !in_array($key, $fields, true) && !isset($keys[$key]), "Remove the duplicate $key field. The relationship supplies it.");
            $keys[$key] = true;
            $required = empty($link['nullable']) ? '->required()' : '';
            if (!$existing) {
                ensureStudio(!in_array($key, ['id','created_at','updated_at','deleted_at'], true), 'Reserved foreign key.');
                $optional = $required ? '' : '->nullable()';
                $foreign[$key] = "            \$table->foreignId('$key'){$optional}->constrained('$otherTable');";
            }
            $inputs[] = "            Select::make('$key')->relationship('$method', '$title')->searchable()$required,";
        } elseif ($kind === 'belongsToMany') {
            $inputs[] = "            Select::make('$method')->multiple()->relationship('$method', '$title')->searchable(),";
        } elseif (!empty($link['edit'])) {
            ensureStudio($title !== 'id' && $title !== $key && in_array($title, $other->getFillable(), true), 'Inline editing requires a fillable related text column.');
            $component = $kind === 'hasOne'
                ? "\\Filament\\Schemas\\Components\\Section::make('$method')->relationship('$method')"
                : "\\Filament\\Forms\\Components\\Repeater::make('$method')->relationship()->defaultItems(0)->deletable(false)";
            $inputs[] = "            {$component}->schema([TextInput::make('$title')->required()])->columnSpanFull(),";
        }
        $cells[] = $many
            ? "                TextColumn::make('" . Str::snake($method) . "_count')->counts('$method'),"
            : "                TextColumn::make('$method.$title'),";
    }
    ensureStudio(!array_intersect(array_keys($methods), array_keys($foreign)), 'Relationship names must differ from foreign keys.');
    return [$methods, $inputs, $cells, $up, $down, $foreign];
}

function studioFiles(array $data, array $info): array
{
    $existing = $data['existing'];
    $name = $data['name'];
    $namespace = app()->getNamespace() . 'Models';
    $model = "$namespace\\$name";
    $short = class_basename($model);
    $plural = Str::pluralStudly($short);
    $table = Str::snake($plural);
    $files = [];
    $columns = $fillable = $casts = $relations = $inputs = $cells = [];
    $reserved = ['id', 'created_at', 'updated_at', 'deleted_at'];
    if ($existing) {
        ensureStudio(in_array($name, $info['models'], true) && $data['resource'], 'Choose an existing model and a resource panel.');
    } else {
        ensureStudio(preg_match('/^[A-Z][A-Za-z0-9]*$/D', $name), 'Enter a model name such as Product.');
        try {
            token_get_all("<?php class $name {}", TOKEN_PARSE);
        } catch (ParseError) {
            $suggestion = strtolower($name) === 'match' ? 'WrestlingMatch' : $name . 'Record';
            throw new InvalidArgumentException("$name is reserved in PHP. Try $suggestion instead.");
        }
        ensureStudio(!class_exists($model), "A model named $name already exists.");
        ensureStudio(realpath(app_path()) === realpath(base_path('app')) && realpath(database_path()) === realpath(base_path('database')), 'Studio requires standard app and database paths.');
        ensureStudio(!glob(database_path("migrations/*_create_{$table}_table.php")), "A create migration for $table already exists.");
    }
    ensureStudio(is_array($data['fields']) && (count($data['fields']) > 0 || !empty($data['relationships'])), 'Add a field or relationship.');
    [$relations, $linkInputs, $linkCells, $up, $down, $foreign] = studioRelationships($data, $info, $model, $table);
    foreach ($data['fields'] as $field) {
        $key = $field['name'];
        $type = $field['type'];
        ensureStudio(preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $key) && !in_array($key, $reserved, true), "Invalid, duplicate or reserved field: $key");
        $reserved[] = $key;
        ensureStudio(in_array($type, ['string','text','integer','decimal','boolean','date','dateTime','json','foreignId'], true), 'Unknown column type.');
        $nullable = $field['nullable'];
        $unique = $field['unique'];
        $column = "            \$table->{$type}('$key'" . ($type === 'decimal' ? ', 12, 2' : '') . ')';
        if ($nullable) $column .= '->nullable()';
        $default = $field['default'] ?? '';
        if ($default !== '') {
            ensureStudio(!$existing && is_string($default) && in_array($type, ['string', 'integer', 'decimal', 'boolean'], true), 'Unsupported default value.');
            if ($type === 'boolean') {
                ensureStudio(in_array($default, ['0', '1'], true), 'Boolean defaults must be 0 or 1.');
                $default = $default === '1';
            } elseif ($type === 'integer') {
                $default = filter_var($default, FILTER_VALIDATE_INT, ['options' => ['min_range' => -2147483648, 'max_range' => 2147483647]]);
                ensureStudio($default !== false, 'Enter a valid 32-bit integer default.');
            } elseif ($type === 'decimal') {
                ensureStudio(preg_match('/^-?\d{1,10}(\.\d{1,2})?$/D', $default), 'Enter a decimal default with up to two decimal places.');
            }
            $column .= '->default(' . var_export($default, true) . ')';
        }
        if ($unique) $column .= '->unique()';
        $input = "TextInput::make('$key')";
        $cell = "TextColumn::make('$key')";
        if ($type === 'foreignId') {
            $target = $field['target'];
            ensureStudio(!$existing && in_array($target, $info['models'], true) && str_ends_with($key, '_id'), 'Choose a related model and use a field ending in _id.');
            $related = "$namespace\\$target";
            $instance = new $related;
            ensureStudio($instance->getKeyType() === 'int' && $instance->getKeyName() === 'id', 'Relationships require an integer id.');
            $method = Str::camel(substr($key, 0, -3));
            ensureStudio(!method_exists(Model::class, $method) && !in_array(strtolower($method), array_map('strtolower', array_keys($relations)), true) && !in_array($method, array_column($data['fields'], 'name')), 'Relationship name conflicts with a field or method.');
            $column .= '->constrained(' . var_export($instance->getTable(), true) . ')';
            $relations[$method] = "\n    public function {$method}(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsTo\n    {\n        return \$this->belongsTo(\\{$related}::class, '$key');\n    }\n";
            $input = "Select::make('$key')->relationship('$method', 'id')->searchable()";
        }
        if ($type === 'string') {
            $input .= '->maxLength(255)';
        }
        if ($type === 'integer') $input .= '->integer()';
        if ($type === 'decimal') $input .= '->numeric()->step(0.01)';
        if ($type === 'text') $input = "Textarea::make('$key')";
        if ($type === 'date') $input = "DatePicker::make('$key')";
        if ($type === 'dateTime') $input = "DateTimePicker::make('$key')";
        if ($type === 'json') $input = "KeyValue::make('$key')";
        if ($type === 'boolean') {
            $input = "Toggle::make('$key')";
            $cell = "IconColumn::make('$key')->boolean()";
        }
        if ($default !== '') $input .= '->default(' . var_export($default, true) . ')';
        if (!$nullable && $type !== 'boolean') $input .= '->required()';
        if ($unique) $input .= '->unique(ignoreRecord: true)';
        if (($field['label'] ?? '') !== '') {
            ensureStudio(is_string($field['label']), 'Invalid display label.');
            $label = '->label(' . var_export($field['label'], true) . ')';
            $input .= $label;
            $cell .= $label;
        }
        if (!empty($field['wide'])) $input .= '->columnSpanFull()';
        $inputs[] = "            $input,";
        if ($type !== 'json' && ($field['inTable'] ?? true)) {
            if (in_array($type, ['string','text'], true) && ($field['search'] ?? ($type === 'string'))) $cell .= '->searchable()';
            if ($field['sort'] ?? true) $cell .= '->sortable()';
            $cells[] = "                $cell,";
        }
        $columns[] = "$column;";
        $fillable[] = "'$key'";
        $cast = ['date' => 'date', 'dateTime' => 'datetime', 'decimal' => 'decimal:2', 'json' => 'array', 'boolean' => 'boolean', 'integer' => 'integer'][$type] ?? null;
        if ($cast) $casts[] = "        '$key' => '$cast',";
    }
    if ($data['resource']) {
        // Wrap from the last heading backwards so earlier field indexes stay valid.
        $end = count($inputs);
        for ($i = $end - 1; $i >= 0; $i--) {
            $section = $data['fields'][$i]['section'] ?? null;
            if (!$section) continue;
            $heading = trim($section['name']);
            ensureStudio($heading !== '', 'Give each form section a title.');
            $component = '            \Filament\Schemas\Components\Section::make(' . var_export($heading, true) . ')';
            if (!empty($section['icon'])) $component .= "\n                ->icon(" . studioIcon($section['icon']) . ')';
            if (!empty($section['collapsible'])) $component .= "\n                ->collapsible()";
            $children = array_slice($inputs, $i, $end - $i);
            $component .= "\n                ->columns(2)->columnSpanFull()->schema([\n        " . implode("\n        ", $children) . "\n                ]),";
            array_splice($inputs, $i, $end - $i, [$component]);
            $end = $i;
        }
    }
    $inputs = array_merge($inputs, $linkInputs);
    $cells = array_merge($cells, $linkCells);
    if (!$existing) {
        foreach ($foreign as $key => $definition) {
            $columns[] = $definition;
            $fillable[] = "'$key'";
        }
        $after = $up ? "\n" . implode("\n", $up) : '';
        $before = $down ? implode("\n", array_reverse($down)) . "\n" : '';
        $props = '    protected $fillable = [' . implode(', ', $fillable) . "];\n";
        if ($casts) $props .= "\n    protected \$casts = [\n" . implode("\n", $casts) . "\n    ];\n";
        if ($data['soft']) {
            $props = "    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n" . $props;
            $columns[] = '            $table->softDeletes();';
        }
        $props .= implode('', $relations);
        $files["app/Models/$short.php"] = <<<PHP
<?php

namespace $namespace;

class $short extends \Illuminate\Database\Eloquent\Model
{
$props}
PHP;
        $fields = implode("\n", $columns);
        $stamp = date('Y_m_d_His');
        $files["database/migrations/{$stamp}_create_{$table}_table.php"] = <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('$table', function (Blueprint \$table) {
            \$table->id();
$fields
            \$table->timestamps();
        });$after
    }

    public function down(): void
    {
{$before}        Schema::dropIfExists('$table');
    }
};
PHP;
    }
    if ($data['resource']) {
        $panel = $info['panels'][$data['panel']] ?? null;
        ensureStudio($panel && $panel['path'] === $data['path'], 'Select a registered Filament 4 or 5 panel.');
        $dir = $panel['path'] . "/$plural";
        $ns = $panel['namespace'] . "\\$plural";
        $resource = "{$short}Resource";
        ensureStudio(!class_exists("$ns\\$resource") && !class_exists($panel['namespace'] . "\\$resource"), 'This resource already exists.');
        $group = var_export(trim($data['group']) ?: null, true);
        $navigation = '';
        if (!empty($data['icon'])) {
            $navigation .= "\n    protected static string|\\BackedEnum|null \$navigationIcon = " . studioIcon($data['icon']) . ';';
        }
        $label = trim($data['navigationLabel'] ?? '');
        if ($label !== '') $navigation .= "\n    protected static ?string \$navigationLabel = " . var_export($label, true) . ';';
        if (($data['sort'] ?? '') !== '') {
            $sort = filter_var($data['sort'], FILTER_VALIDATE_INT);
            ensureStudio($sort !== false, 'Enter a whole number for sidebar order.');
            $navigation .= "\n    protected static ?int \$navigationSort = $sort;";
        }
        $form = implode("\n", $inputs);
        $list = implode("\n", $cells ?: ["                TextColumn::make('id'),"]);
        $view = $data['view'] ? 'ViewAction::make(), ' : '';
        $title = $data['title'] ?? '';
        ensureStudio($title === '' || in_array($title, array_column($data['fields'], 'name'), true), 'Choose a valid title field.');
        $title = var_export($title ?: null, true);
        $pages = ['index' => ["Manage$plural", 'ManageRecords', '/']];
        if (!empty($data['separate'])) {
            $pages = [
                'index' => ["List$plural", 'ListRecords', '/'],
                'create' => ["Create$short", 'CreateRecord', '/create'],
                'edit' => ["Edit$short", 'EditRecord', '/{record}/edit'],
            ];
            if ($data['view']) $pages['view'] = ["View$short", 'ViewRecord', '/{record}'];
        }
        $routes = [];
        foreach ($pages as $key => [$page, $base, $route]) {
            $routes[] = "            '$key' => Pages\\{$page}::route('$route'),";
            $header = $key === 'index' ? <<<'HEADER'

    protected function getHeaderActions(): array
    {
        return [\Filament\Actions\CreateAction::make()];
    }

HEADER : '';
            $files["$dir/Pages/$page.php"] = <<<PHP
<?php

namespace $ns\Pages;

class $page extends \Filament\Resources\Pages\\$base
{
    protected static string \$resource = \\{$ns}\\{$resource}::class;
$header}
PHP;
        }
        $routes = implode("\n", $routes);
        $files["$dir/$resource.php"] = <<<PHP
<?php

namespace $ns;

use Filament\Actions\{DeleteAction, EditAction, ViewAction};
use Filament\Forms\Components\{DatePicker, DateTimePicker, KeyValue, Select, Textarea, TextInput, Toggle};
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\{IconColumn, TextColumn};
use Filament\Tables\Table;

class $resource extends Resource
{
    protected static ?string \$model = \\{$model}::class;
    protected static string|\UnitEnum|null \$navigationGroup = $group;$navigation
    protected static ?string \$recordTitleAttribute = $title;

    public static function form(Schema \$schema): Schema
    {
        return \$schema->columns(2)->components([
$form
        ]);
    }

    public static function table(Table \$table): Table
    {
        return \$table
            ->columns([
$list
            ])
            ->recordActions([{$view}EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
$routes
        ];
    }
}
PHP;
    }
    foreach ($files as &$code) {
        $code .= "\n";
        token_get_all($code, TOKEN_PARSE);
    }
    return $files;
}

try {
    require getcwd() . '/vendor/autoload.php';
    $app = require getcwd() . '/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $request = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    $info = studioInfo($app);
    $result = $info;
    if (isset($request['inspect'])) {
        $name = $request['inspect'];
        ensureStudio(in_array($name, $info['models'], true), 'Unknown model.');
        $class = $app->getNamespace() . 'Models\\' . $name;
        $model = new $class;
        $fields = array_diff($model->getFillable(), $model->getHidden(), [$model->getKeyName(), 'created_at', 'updated_at', 'deleted_at']);
        if ($model->getVisible()) $fields = array_intersect($fields, $model->getVisible());
        $result = [];
        foreach ($fields as $field) {
            $cast = explode(':', $model->getCasts()[$field] ?? '')[0];
            if (in_array($cast, ['encrypted', 'hashed'], true) || preg_match('/password|secret|token|api_key/i', $field)) continue;
            $type = match ($cast) {
                'bool', 'boolean' => 'boolean',
                'int', 'integer' => 'integer',
                'date', 'immutable_date' => 'date',
                'datetime', 'immutable_datetime' => 'dateTime',
                'decimal' => 'decimal',
                'array', 'json' => 'json',
                default => 'string',
            };
            $result[] = ['name' => $field, 'type' => $type];
        }
    } elseif (isset($request['draft'])) {
        $result = studioFiles($request['draft'], $info);
    } elseif ($info['panels'] && InstalledVersions::isInstalled('blade-ui-kit/blade-heroicons')) {
        $directory = InstalledVersions::getInstallPath('blade-ui-kit/blade-heroicons') . '/resources/svg';
        foreach (glob("$directory/o-*.svg") ?: [] as $path) {
            $key = basename($path, '.svg');
            if (Heroicon::tryFrom($key)) {
                $result['icons'][$key] = 'data:image/svg+xml;base64,' . base64_encode(file_get_contents($path));
            }
        }
    }
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage());
    exit(1);
}
