import { execSync } from 'node:child_process';

/** Database demo yang segar sebelum E2E berjalan. */
export default function globalSetup() {
    execSync('php artisan migrate:fresh --seed --force', { stdio: 'inherit' });
}
