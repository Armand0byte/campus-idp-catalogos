/** Pantalla de entrada tras iniciar sesión (o al abrir /app): admins a su lista de usuarios, el resto a su perfil. */
export function rutaDeInicio(roles = []) {
    return roles.includes("ADMIN") ? "/app/usuarios" : "/app/perfil";
}
