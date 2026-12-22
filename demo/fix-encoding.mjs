// Beberapa host (termasuk artefak Claude) menolak karakter U+FFFD mentah di HTML.
// Beberapa library menyimpan karakter itu sebagai literal di dalam string JS,
// jadi kita ganti dengan escape \uFFFD yang artinya sama persis.
import { readFileSync, writeFileSync } from 'node:fs';

const file = new URL('./dist/index.html', import.meta.url);
writeFileSync(file, readFileSync(file, 'utf8').replaceAll('\uFFFD', '\\uFFFD'));
