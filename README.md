<p align="center">
  <img src="./build/icon.png" height="128">
</p>
<h1 align="center">Laravel Kit</h1>
<div align="center">
  A simple and elegant desktop application for managing your Laravel applications.<br>
  <sub>Available for Windows, Linux and macOS.</sub>
</div>
<br>
<div align="center">
  <!-- Version -->
  <a href="https://github.com/tmdh/laravel-kit/releases/latest">
    <img src="https://badgen.net/github/release/tmdh/laravel-kit" alt="Get the latest release">
  </a>
</div>
<div align="center">
  <h3>
    <a href="https://tmdh.github.io/laravel-kit/">
      Website
    </a>
    <span> | </span>
    <a href="https://github.com/tmdh/laravel-kit#features">
      Features
    </a>
    <span> | </span>
    <a href="https://github.com/tmdh/laravel-kit#download">
      Installation
    </a>
    <span> | </span>
    <a href="https://github.com/tmdh/laravel-kit#contribution">
      Contribution
    </a>
    <span> | </span>
    <a href="https://github.com/tmdh/laravel-kit/wiki">
      Documentation
    </a>
  </h3>
</div>
<div align="center">
  <sub>
  Built with ❤︎ by <a href="https://github.com/tmdh">Tareque Md Hanif</a>
  </sub>
</div>

## Features

- No configuration required.
- Execute Artisan commands easily in a nice interface.
- Tinker with your project in a magical code editor.
- Serve your Laravel application locally with a click of a button (so convenient :star_struck: ).
- Beautiful user interface inspired by VSCode and dark theme.
- Artisan commands are retrieved from your Laravel project.

## Installation

PHP must be installed in your system.

### Windows

[Download the setup file (.exe)](https://github.com/tmdh/laravel-kit/releases/latest) and install it. Updates will be checked automatically.

### macOS

The recommended way to install on macOS is by using [brew](https://brew.sh/).

```
brew install laravel-kit --no-quarantine
```

Or, you can download the dmg file from the [Releases](https://github.com/tmdh/laravel-kit/releases/latest) page. Note that the dmg release is not code signed. [Installation instructions for dmg](https://github.com/tmdh/laravel-kit/issues/40#issuecomment-1085726076)

### Ubuntu and other derivatives

Run these commands from the terminal:

```
wget https://github.com/tmdh/laravel-kit/releases/download/v2.0.9/laravel-kit_2.0.9_amd64.deb
sudo apt install ./laravel-kit_2.0.9_amd64.deb
```

### Arch Linux

It is available in the Arch User Repository (AUR) as [laravel-kit](https://aur.archlinux.org/packages/laravel-kit).

### Other Linux distributions

Only AppImage format is available for other Linux distributions. Download it from the [Releases](https://github.com/tmdh/laravel-kit/releases/latest) page. Proper methods will be added very soon.

## Screenshots

<h4 align="center"> :high_brightness: themes :crescent_moon: </h4>

|               Light                |               Dark                |
| :--------------------------------: | :-------------------------------: |
| ![](screenshots/artisan-light.jpg) | ![](screenshots/artisan-dark.jpg) |
| ![](screenshots/tinker-light.jpg)  | ![](screenshots/tinker-dark.jpg)  |

## Studio

Open a trusted Laravel project with Composer dependencies installed, then select **Studio**. Studio boots the project with the configured PHP CLI. Refresh the project to rescan models and panels. Refreshing or leaving the tab discards the current draft.

1. Choose **New model** to create an Eloquent model and migration. Use **Existing model** to build a resource without changing the model. Check suggested fillable fields and casts against your schema.
2. Add fields and select types. When generating a resource, use **Form** to drag fields into order or move them with the arrow buttons. Use **Table** to preview sample rows and customize column visibility, search and sorting. **Schema** shows all fields. These views share one field order.
3. Choose **Add relationship** for each related model. For a new model, choose the other model and answer the two questions about how many records can connect in each direction. For an existing model, select a detected method and its related model.
4. Optionally choose a Filament panel, record title and dialog or separate-page layout. Review authorization policies and fields before exposing a resource.
5. Choose **Preview PHP** and review the files. **Create files** writes new files only.
6. If Studio created a migration, check the project's database settings. Choose **Run migration** on the success screen and confirm to apply just that file. Cancel leaves the files in place. Other pending migrations are skipped, so any tables this migration depends on must already exist. Studio shows the Artisan output and never uses `--force`.

### Resource appearance

In **Form**, select the first field of a group and click **Start section here**. Give the section a title, choose an icon and optionally enable collapsing. It includes all following fields up to the next heading. Moving or removing the first field moves or removes its heading. Relationship controls appear after the field sections.

Under **Filament resource → Sidebar appearance**, set a menu label, navigation group and sort order. For example, group Wrestlers and Championships under Competition and give Championships the trophy icon. The picker searches outline Heroicons installed in the project. Studio suggests group names declared as strings on the selected panel's existing resources. These settings apply to newly generated resources.

### Choosing a relationship

Open **Show me examples** in step 3 for a quick guide. Try a new Product with an existing Category. If a product can be in one category and a category can contain several products, choose **At most one** and **Several**, in that order. Studio recommends `belongsTo` and supplies `category_id`. Choose a readable field such as `title` if available. You can preview the PHP and go back without creating files.

![Studio relationship helper](screenshots/studio-relationships.png)

Start with the record you are editing. For example, an author has many posts and a post belongs to an author. Both use the same `posts.author_id` column.

| Current model | Relationship | Related model | Database | Generated Filament UI |
| --- | --- | --- | --- | --- |
| Post | belongsTo | Author | posts.author_id | Single select and related value |
| Author | hasMany | Post | posts.author_id | Count and optional repeater |
| User | hasOne | Profile | Unique profiles.user_id | Related value and optional section |
| Post | belongsToMany | Tag | post_tag with post_id and tag_id | Multi-select and count |

For a new model, Studio creates the method on that model only. Use related models with integer IDs. Leave the method and key blank for Laravel conventions. For `belongsTo`, remove any duplicate ID field from **Fields**. The relationship supplies the key. Enter a real column such as `name` for human-readable options. For `hasOne`, `hasMany` and `belongsToMany`, check the migration option only if the child column or conventional pivot table still needs to be created. Rolling back drops that column or table and its data.

For an existing model, choose a public method with a declared Eloquent relationship return type and matching target. Studio creates only new resource files. Inline editing supports one fillable text field. Ensure other required columns have defaults and review authorization and tenant scopes before deployment. Generated repeaters disable deletion. See [Eloquent relationships](https://laravel.com/docs/13.x/eloquent-relationships) and [Filament relationships](https://filamentphp.com/docs/5.x/resources/managing-relationships).

Studio targets conventional `app/Models` and `database/migrations` directories. Resources require Filament 4 or 5 with panel resource discovery under `app/`. Field suggestions use model metadata and do not inspect database constraints. The integration test uses Laravel 13 and Filament 5.

Run `node tests/studio.js <vendor-directory>` with PHP CLI, PDO SQLite and a trusted Laravel 13 / Filament 5 vendor directory. The test builds a temporary app and uses both in-memory and temporary SQLite databases.

## Development

Laravel Kit is made with [Electron](https://electronjs.org), [Vue.js 3](https://vuejs.org), [Tailwind CSS](https://tailwindcss.com) and [Vite](https://vitejs.dev).

```bash
# For development,
# Start development server with Vite
yarn run dev:one
# Start Electron
yarn run dev:two

# For production,
# Build files with Vite
yarn run prod
# Make executable
yarn run pack
```

## Documentation

Go to [Laravel Kit wiki](https://github.com/tmdh/laravel-kit/wiki).

---

Copyright © 2018-2022 by [Tareque Md Hanif](https://github.com/tmdh)
