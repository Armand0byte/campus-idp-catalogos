export function evaluarPoliticaClave(val = "") {
    const reglas = {
        longitud: val.length >= 12,
        mayuscula: /[A-Z]/.test(val),
        minuscula: /[a-z]/.test(val),
        numero: /\d/.test(val),
        simbolo: /[^A-Za-z0-9]/.test(val),
    };
    return {
        reglas,
        valida: Object.values(reglas).every(Boolean),
    };
}
