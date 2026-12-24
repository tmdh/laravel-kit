const fs = require("fs");
const path = require("path");

function checkTargets(root, files) {
  for (const file of Object.keys(files)) {
    const parts = file.split("/");
    if (!/^(app\/.+|database\/migrations\/[^/]+)\.php$/.test(file) || parts.some(part => !/^[a-z0-9_]+(?:\.php)?$/i.test(part))) {
      throw Error("Unsupported output path: " + file);
    }
    let current = root;
    for (const part of parts) {
      current = path.join(current, part);
      const stat = fs.lstatSync(current, { throwIfNoEntry: false });
      if (stat && (stat.isSymbolicLink() || !stat.isDirectory() || current === path.join(root, file))) {
        throw Error("Cannot create " + file + ". Existing files and linked directories are protected.");
      }
    }
  }
}

function createFiles(root, files) {
  checkTargets(root, files);
  const created = [];
  try {
    for (const [file, code] of Object.entries(files)) {
      const target = path.join(root, file);
      fs.mkdirSync(path.dirname(target), { recursive: true });
      const fd = fs.openSync(target, "wx");
      created.push(target);
      try {
        fs.writeFileSync(fd, code);
      } finally {
        fs.closeSync(fd);
      }
    }
  } catch (error) {
    for (const file of created.reverse()) fs.unlinkSync(file);
    throw error;
  }
  return created;
}

function migrationArgs(root, file, code) {
  if (!/^database\/migrations\/\d{4}_\d{2}_\d{2}_\d{6}_create_[a-z0-9_]+_table\.php$/i.test(file)) {
    throw Error("Expected a Studio migration.");
  }
  const target = path.join(root, file);
  if (fs.realpathSync(target) !== path.join(fs.realpathSync(root), file) || fs.readFileSync(target, "utf8") !== code) {
    throw Error("The migration changed after creation. Review it before running it manually.");
  }
  // A directory cannot be loaded as a schema dump on an empty database.
  return ["artisan", "migrate", "--path=" + file, "--schema-path=" + root, "--no-interaction", "--no-ansi"];
}

module.exports = { checkTargets, createFiles, migrationArgs };
