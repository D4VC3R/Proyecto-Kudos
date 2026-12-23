# ADR 0009: Afinidad entre dos personas

**Estado:** aceptada.

## Contexto

«Compara tus gustos», «Almas gemelas» y las recomendaciones de personas afines necesitan un número que diga cuánto se parecen dos personas. Con pocos títulos en común, una coincidencia casual no puede dar un 100 %.

## Decisión

La afinidad sale de las notas (0–100) de los títulos visibles que han valorado los dos, centradas en 60:

```
s = Σ(a−60)(b−60) / √(Σ(a−60)² · Σ(b−60)²)      de −1 a 1; 0 si alguno de los dos sumatorios es 0
afinidad = 50 + 50 · s · n / (n + 5)            n = títulos en común
```

- **50 es «ni parecidos ni opuestos».** Por encima coinciden en lo que les gusta y en lo que no; por debajo, uno disfruta lo que el otro rechaza.
- **El centro es fijo**, no la media de cada persona: quien solo valora lo que le gusta tiene una media alta, y restarla convertiría un 80 en un «no me gusta».
- **`n / (n + 5)` acerca a 50 las parejas con pocos títulos.** Dos personas con las mismas notas tienen un 75 con 5 títulos en común y un 90 con 20.
- **Con menos de 5 títulos en común no hay porcentaje**, sino cuántos faltan. Cada categoría sigue la misma fórmula y el mismo mínimo con sus propios títulos.
- **La *wishlist* es una señal secundaria:** cada título que los dos quieren ver suma 1 punto al total, hasta 5 y sin pasar de 100. No cuenta para el mínimo ni para las categorías.
- El porcentaje se redondea a un entero al final.

### Ejemplo

| Título | Ana | Luis | a−60 | b−60 | Producto |
|---|---|---|---|---|---|
| 1 | 90 | 80 | 30 | 20 | 600 |
| 2 | 80 | 90 | 20 | 30 | 600 |
| 3 | 70 | 50 | 10 | −10 | −100 |
| 4 | 40 | 40 | −20 | −20 | 400 |
| 5 | 60 | 70 | 0 | 10 | 0 |

Los productos suman 1500, y los cuadrados, 1800 y 1900: `s = 1500 / √(1800 · 1900) = 0,811`. Con 5 títulos se queda en `0,811 · 5/10 = 0,406`, y la afinidad es `50 + 50 · 0,406 = 70`. Si además comparten tres títulos en la *wishlist*, 73.

## Consecuencias

- Es simétrica: da lo mismo comparar a Ana con Luis que a Luis con Ana.
- El 100 es excepcional: sin la *wishlist*, el redondeo solo llega con 495 títulos en común y gustos idénticos.
- Mide hacia dónde se aleja cada nota de 60, no cuánto: si una persona pone 70 a todo y la otra 100, `s` vale 1. Las diferencias grandes se ven en los desacuerdos.
- Parámetros: `config/affinity.php`; cálculo: `app/Services/Social/AffinityService.php`.
