// Urutkan dengan drag & drop (SortableJS) → simpan ke endpoint reorder (ids berurutan).
// DOM yang dipindah SortableJS dikembalikan dulu, lalu array reaktif yang diubah → Vue tetap sinkron.
import { onBeforeUnmount, onMounted } from 'vue';

export function useSortable(elementRef, { list, url, enabled = () => true }) {
    let sortable = null;

    onMounted(async () => {
        if (!elementRef.value) return;
        const { default: Sortable } = await import('sortablejs');
        sortable = Sortable.create(elementRef.value, {
            handle: '[data-drag]',
            animation: 150,
            ghostClass: 'opacity-40',
            filter: '[data-no-drag]',
            onStart: (evt) => {
                if (!enabled()) evt.preventDefault?.();
            },
            onEnd: async ({ oldIndex, newIndex, item, from }) => {
                if (oldIndex === newIndex) return;
                from.removeChild(item);
                from.insertBefore(item, from.children[oldIndex] ?? null);

                const items = list.value;
                const [moved] = items.splice(oldIndex, 1);
                items.splice(newIndex, 0, moved);

                try {
                    const response = await fetch(typeof url === 'function' ? url() : url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                        },
                        body: JSON.stringify({ ids: items.map((i) => i.id) }),
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(data.message || 'Gagal menyimpan urutan.');
                    window.dispatchEvent(new CustomEvent('app-toast', { detail: { message: data.message || 'Urutan disimpan.', type: 'success' } }));
                } catch (e) {
                    // Gagal → kembalikan urutan semula.
                    const [back] = items.splice(newIndex, 1);
                    items.splice(oldIndex, 0, back);
                    window.dispatchEvent(new CustomEvent('app-toast', { detail: { message: e.message, type: 'error' } }));
                }
            },
        });
    });

    onBeforeUnmount(() => sortable?.destroy());
}
