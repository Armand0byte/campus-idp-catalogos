import { ref, watch } from "vue";

export function useDebounce(sourceRef, delayMs = 300) {
    const debounced = ref(sourceRef.value);
    let timer = null;

    watch(sourceRef, (nuevoValor) => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            debounced.value = nuevoValor;
        }, delayMs);
    });

    return debounced;
}
