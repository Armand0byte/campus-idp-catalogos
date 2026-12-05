import { defineStore } from "pinia";
import { ref } from "vue";

export const useToastStore = defineStore("toast", () => {
    const items = ref([]);

    function push(mensaje, tipo = "info", duracionMs = 4500) {
        const id = crypto.randomUUID?.() || `${Date.now()}-${Math.random()}`;
        items.value.push({ id, mensaje, tipo });
        if (duracionMs > 0) {
            setTimeout(() => remove(id), duracionMs);
        }
    }

    function remove(id) {
        items.value = items.value.filter((t) => t.id !== id);
    }

    return {
        items,
        remove,
        info: (m) => push(m, "info"),
        success: (m) => push(m, "success"),
        warning: (m) => push(m, "warning"),
        error: (m) => push(m, "error", 6000),
    };
});
