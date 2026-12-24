import { ConnectionOpenProjectResponse } from "../../shared/types.js";

export interface Connection {
  dir: string;
  php: string;
  openProject(): Promise<ConnectionOpenProjectResponse>;
  artisan(fullCommand: string): Promise<string>;
  startServe(): number | undefined;
  tinker(code: string): Promise<string>;
}
