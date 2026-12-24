import { exec } from "child_process";
import { join } from "path";
import { randomUUID } from "crypto";
import { checkTargets, createFiles, migrationArgs } from "./studio.js";
import { ipcMain, dialog, shell } from "electron";
import kill from "tree-kill";
import which from "which";
import { execa } from "execa";
import killSync from "./tree-kill-sync.js";
import { store } from "./store.js";
import { connectionFactory, Connection } from "./connections/index.js";

let activeConnection: Connection | null = null;

function getActiveConnection(): Connection {
  if (!activeConnection) {
    throw new Error("No active connection. Open a project first.");
  }
  return activeConnection;
}

export default async function () {
  let preview: { connection: Connection; id: string; files: Record<string, string> } | undefined;
  let pending: { connection: Connection; id: string; file: string; code: string } | undefined;
  ipcMain.handle("studio", async (_, { dir, draft, inspect, save, migrate }) => {
    const connection = getActiveConnection();
    if (dir !== connection.dir) throw Error("Project changed. Reopen Studio.");
    if (migrate) {
      const job = pending;
      if (!job || job.connection !== connection || job.id !== migrate) throw Error("This migration is no longer available.");
      const { response } = await dialog.showMessageBox({
        type: "warning", title: "Run migration", buttons: ["Cancel", "Run migration"], defaultId: 0, cancelId: 0,
        message: "Apply this migration to the project's configured database?",
        detail: dir + "\n\n" + job.file + "\n\nCheck your database settings first. This can change existing tables."
      });
      if (response !== 1) return null;
      if (pending !== job || activeConnection !== connection) throw Error("Project or migration changed. Request cancelled.");
      const args = migrationArgs(dir, job.file, job.code);
      pending = undefined;
      const result = await execa(connection.php, args, { cwd: dir, all: true, reject: false });
      return { failed: result.failed, output: result.all?.trim() || (result.failed ? result.shortMessage : "") };
    }
    if (save) {
      if (preview?.connection !== connection || preview.id !== save) throw Error("Preview expired. Preview again.");
      const { files } = preview;
      preview = undefined;
      const created = createFiles(dir, files);
      const file = Object.keys(files).find(name => name.startsWith("database/migrations/"));
      pending = file ? { connection, id: save, file, code: files[file] } : undefined;
      return { created, file };
    }
    const result = await execa(connection.php, [join(__dirname, "studio.php")], {
      cwd: dir, input: JSON.stringify({ draft, inspect }), reject: false
    });
    if (result.failed) throw Error(result.stderr || "Studio could not load the Laravel project.");
    const data = JSON.parse(result.stdout);
    if (!draft) return data;
    checkTargets(dir, data);
    for (const [file, code] of Object.entries<string>(data)) {
      const lint = await execa(connection.php, ["-l"], { cwd: dir, input: code, reject: false });
      if (lint.failed) throw Error(file + " " + (lint.stderr || lint.stdout));
    }
    const id = randomUUID();
    preview = { connection, id, files: data };
    return { id, files: data };
  });
  ipcMain.on("killSync", (e, pid) => {
    killSync(pid, "SIGKILL");
  });

  ipcMain.on("dialogError", (e, message) => {
    if (message === "phpNotFound") {
      message = "php executable not found.\r\nGo to Settings and choose an executable.";
    }
    dialog.showErrorBox("Error", message);
  });

  ipcMain.handle("dialogFolder", async () => {
    const result = await dialog.showOpenDialog({
      title: "Open project...",
      buttonLabel: "Open",
      properties: ["openDirectory"]
    });
    return result;
  });

  ipcMain.handle("kill", async (e, pid) => {
    kill(pid, "SIGKILL");
  });

  ipcMain.on("showItemInFolder", (e, message) => {
    shell.showItemInFolder(message);
  });

  ipcMain.on("openInEditor", (e, dir) => {
    exec(store.get("editor"), { cwd: dir });
  });

  ipcMain.on("openExternal", (e, message) => {
    shell.openExternal(message);
  });

  ipcMain.handle("choosePhpExecutable", async () => {
    const result = await dialog.showOpenDialog({ title: "Select php executable", properties: ["openFile"] });
    return result;
  });

  ipcMain.handle("getPhpVersion", async () => {
    try {
      const { stdout } = await execa(store.get("php"), ["-v"]);
      return stdout;
    } catch (e) {
      return "PHP detection failed.";
    }
  });

  ipcMain.handle("getStore", (e, key) => {
    return store.get(key);
  });

  ipcMain.handle("setStore", (e, { key, value }) => {
    return store.set(key, value);
  });

  ipcMain.handle("openProject", async (e, factoryOptions) => {
    activeConnection = connectionFactory(factoryOptions);
    return await activeConnection.openProject();
  });

  ipcMain.handle("artisan", async (e, { fullCommand }) => {
    return await getActiveConnection().artisan(fullCommand);
  });

  ipcMain.handle("tinker", async (e, { code }) => {
    return await getActiveConnection().tinker(code);
  });

  ipcMain.handle("startServe", () => {
    return getActiveConnection().startServe();
  });

  if (store.get("php") === "") {
    try {
      const resolvedPath = await which("php");
      store.set("php", resolvedPath);
    } catch (e) {
      dialog.showErrorBox("Error", "php executable not found.\r\nGo to Settings and choose an executable.");
    }
  }
}
