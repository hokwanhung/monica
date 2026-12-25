import { spawnSync } from 'node:child_process';

const files = process.argv.slice(2);
const result = spawnSync('php', ['vendor/bin/pint', ...files], {
  stdio: 'inherit',
  windowsHide: true,
});

if (result.error) {
  console.error(result.error.message);
  process.exit(1);
}

process.exit(result.status ?? 1);
