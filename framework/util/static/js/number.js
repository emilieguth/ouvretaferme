/**
 * Le texte d'un nombre formaté par le navigateur (`Intl.NumberFormat`, `toLocaleString()`), l'espace insécable U+00A0
 * entre ses milliers, comme `\util\TextUi::number()`, `money()` et `pc()` côté serveur. Le français du navigateur y met
 * l'espace fine insécable U+202F, qui mesure 1,59 px en DM Sans à 12 px et disparaît derrière un « 1 » : « 1 411 € » s'y
 * lit « 1411 € ». Une langue qui sépare ses milliers par un autre signe, la virgule de l'anglais, n'écrit pas U+202F et
 * garde son texte.
 */
function visibleThousands(text) {
	return text.replaceAll('\u202F', '\u00A0');
}
