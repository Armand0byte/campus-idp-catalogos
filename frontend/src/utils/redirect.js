// Solo rutas internas: evita open redirect (//evil.com, https://...)
export function destinoSeguro(valor, porDefecto = "/app/usuarios") {
    return typeof valor === "string" && valor.startsWith("/") && !valor.startsWith("//")
        ? valor
        : porDefecto;
}
