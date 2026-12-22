<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{ status: number }>();
const info = computed(
    () =>
        ({
            403: { title: 'Akses ditolak', text: 'Anda tidak memiliki izin untuk membuka halaman ini.' },
            404: { title: 'Halaman tidak ditemukan', text: 'Halaman yang Anda cari tidak ada atau sudah dihapus.' },
            503: { title: 'Sedang pemeliharaan', text: 'Layanan sedang diperbarui. Coba lagi beberapa saat lagi.' },
        })[props.status] ?? { title: 'Terjadi kesalahan', text: 'Maaf, terjadi kesalahan pada server.' },
);
</script>

<template>
    <Head :title="info.title" />
    <div class="mx-auto max-w-md py-20 text-center">
        <p class="text-5xl font-semibold text-brand-600">{{ status }}</p>
        <h1 class="mt-4 text-xl font-semibold">{{ info.title }}</h1>
        <p class="mt-2 text-slate-500">{{ info.text }}</p>
        <Link :href="route('dashboard')" class="mt-6 btn-primary">Kembali ke Dashboard</Link>
    </div>
</template>
