// Cek file SEBELUM diunggah (ukuran, jenis, jumlah) agar pengguna langsung tahu masalahnya,
// bukan menunggu upload selesai lalu mendapat pesan "gagal diunggah". Server tetap memvalidasi ulang.

/**
 * @param {File[]} files
 * @param {{ maxMb?: number, extensions?: string[]|null, maxCount?: number|null }} rules
 * @returns {{ code: 'count'|'size'|'type', name?: string, max?: number, types?: string }|null}
 */
export function checkFiles(files, { maxMb = 10, extensions = null, maxCount = null } = {}) {
    if (maxCount && files.length > maxCount) return { code: 'count', max: maxCount };

    for (const file of files) {
        if (file.size > maxMb * 1024 * 1024) return { code: 'size', name: file.name, max: maxMb };

        const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
        if (extensions && !extensions.includes(ext)) {
            return { code: 'type', name: file.name, types: extensions.map((e) => e.toUpperCase()).join(', ') };
        }
    }

    return null;
}

/** Nilai atribut accept untuk <input type="file"> dari daftar ekstensi. */
export const acceptFrom = (extensions) => (extensions?.length ? extensions.map((e) => `.${e}`).join(',') : undefined);
