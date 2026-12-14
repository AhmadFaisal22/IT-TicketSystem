import type { FullConfig } from '@playwright/test'
import { rm } from 'node:fs/promises'
import { basename, dirname } from 'node:path'
import { tmpdir } from 'node:os'

export default async function removeBrowserDatabase(config: FullConfig) {
  const database = config.metadata.browserDatabase
  if (typeof database === 'string' && dirname(database) === tmpdir() && /^helpdesk-browser-[a-f0-9-]{36}\.sqlite$/.test(basename(database))) {
    await rm(database, { force: true })
  }
}
