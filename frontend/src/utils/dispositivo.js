/** Describe un User-Agent en una frase corta («Firefox en Linux»). No es una detección exhaustiva. */
export function describirDispositivo(userAgent) {
    const ua = String(userAgent ?? "");
    if (!ua.trim()) return "Dispositivo desconocido";

    // El orden importa: Edge y Opera dicen «Chrome»; Chrome dice «Safari».
    const navegador = [
        [/Edg(e|A|iOS)?\//, "Edge"],
        [/OPR\/|Opera/, "Opera"],
        [/Firefox\/|FxiOS\//, "Firefox"],
        [/Chrome\/|CriOS\//, "Chrome"],
        [/Safari\//, "Safari"],
    ].find(([patron]) => patron.test(ua))?.[1];

    // iPhone/iPad dicen «like Mac OS X»; Android dice «Linux»: se prueban antes.
    const sistema = [
        [/iPhone|iPad|iPod/, "iOS"],
        [/Android/, "Android"],
        [/Windows/, "Windows"],
        [/Mac OS X|Macintosh/, "macOS"],
        [/CrOS/, "ChromeOS"],
        [/Linux|X11/, "Linux"],
    ].find(([patron]) => patron.test(ua))?.[1];

    if (navegador && sistema) return `${navegador} en ${sistema}`;
    return navegador ?? sistema ?? ua.slice(0, 40);
}
