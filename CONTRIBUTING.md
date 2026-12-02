# Contribuir al sistema de identidad y catálogos

## Ramas y revisión

1. Rodrigo (`@Armand0byte`) asigna cada tarea y crea su rama desde `main`. Usen nombres como `feature/idp-perfil`, `feature/catalogo-facultades` o `feature/pwa-navegacion`.
2. Trabaja en tu rama y sube tus commits a esa misma rama. Puedes actualizar la lista de ramas con `git fetch origin` y abrir la que te asignaron con `git switch --track origin/<rama>` la primera vez.
3. Abre un pull request con `main` como rama base. Indica qué requisito funcional, caso de uso o incidencia cubre y cómo probaste el cambio.
4. Solicita la revisión de Rodrigo. Si pide ajustes, súbelos a la misma rama. Rodrigo verifica los cambios y hace el merge en GitHub.

Este es el acuerdo de trabajo del equipo. La protección automática de `main` está pendiente por el plan actual del repositorio privado.

## Coordinación entre módulos

- **Identidad y Registro Académico.** Acuerden el contrato de altas, bajas y consultas de perfil antes de pedir a otros grupos que lo integren.
- **Catálogos.** Coordinen las migraciones y los códigos de facultades, unidades y carreras antes de compartir datos de prueba.
- **Frontend/PWA.** Alineen las pantallas y los permisos con las operaciones ya acordadas. Usen datos ficticios para las pruebas y capturas.
- **Configuración local.** Compartan las variables de ejemplo en `.env.example`. Mantengan `.env`, contraseñas y llaves de API fuera de Git.
