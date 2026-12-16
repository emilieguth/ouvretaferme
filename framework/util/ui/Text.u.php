<?php
namespace util;

/**
 * Common methods for text
 *
 */
class TextUi {

	/**
	 * Beautify a text
	 *
	 * @param string $text
	 * @return string
	 */
	public static function beautify(string $text): string {

		$text = str_replace([' ?', ' !'], ['&nbsp;?', '&nbsp;!'], $text);

		return $text;

	}

	/**
	 * 'th'ise a number
	 *
	 * @param int $number
	 * @return string
	 */
	public static function th(int $number): string {

		if($number === 1) {
			return s("{position}<sup>er</sup>", ['position' => $number]);
		} else if($number === 2) {
			return s("{position}<sup>ème</sup>", ['position' => $number]);
		} else if($number === 3) {
			return s("{position}<sup>ème</sup>", ['position' => $number]);
		} else {
			return s("{position}<sup>ème</sup>", ['position' => $number]);
		}

	}

	/**
	 *
	 */
	public static function tiny(string $text, bool $link): string {

		$matches = NULL;

		if(preg_match_all('/https?:\/\/((www\.)?[-a-zA-Z0-9@:%._\+~#=]{1,256}\.[a-zA-Z0-9()]{1,6})\b([-a-zA-Z0-9()@:%_\+.~#?&\/\/=]*)/si', $text, $matches) > 0) {

			foreach($matches[0] as $key => $url) {

				if(
					str_ends_with($url, '.') or
					str_ends_with($url, ',')
				) {
					$url = substr($url, 0, -1);
				}

				$shortUrl = $matches[1][$key];

				$text = str_replace(
					$url,
					$link ?
						'<a '.attr('href', $url).' target="_blank">'.$shortUrl.'</a> '.\Asset::icon('box-arrow-up-right').'' :
						'<span '.attr('data-href', $url).' class="color-secondary">'.$shortUrl.'</span> '.\Asset::icon('box-arrow-up-right'),
					$text
				);

			}

		}

		return $text;

	}

	/**
	 * Reduce a number
	 *
	 * @param int $number
	 * @return string
	 */
	public static function reduce(int $number): string {

		if($number < 1000) {
			return $number;
		}

		if($number < 10000) {
			return (floor($number / 100) / 10).'K';
		}

		if($number < 1000000) {
			return floor($number / 1000).'K';
		}

		if($number < 10000000) {
			return (floor($number / 100000) / 10).'M';
		}

		return floor($number / 1000000).'M';

	}

	/**
	 * Switch item
	 */
	public static function switch(array $attributes, bool $on = FALSE, ?string $textOn = NULL, ?string $textOff = NULL): string {

		\Asset::css('util', 'form.css');

		$class = 'field-switch';
		if(array_key_exists('class', $attributes)) {
			$class .= ' '.$attributes['class'];
			unset($attributes['class']);
		}


		if(array_key_exists('disabled', $attributes)) {
			$isDisabled = $attributes['disabled'];
			if($isDisabled) {
				$class .= ' disabled';
				// Le verrou tient au retrait des attributs d'action : `pointer-events: none` n'arrête
				// pas le clavier, qui suit encore le lien.
				unset($attributes['data-ajax'], $attributes['data-confirm'], $attributes['onclick'], $attributes['href']);
			}
			unset($attributes['disabled']);
		} else {
			$isDisabled = FALSE;
		}

		// Un interrupteur qui mène à une adresse reste un lien. Les autres, `href` à NULL compris, sont des
		// boutons : un `<a>` sans `href` ne s'atteint pas au clavier, alors qu'un bouton reçoit le focus et
		// transforme Entrée et Espace en clic, que suivent les gestes délégués (`data-ajax`, `data-confirm`,
		// `onclick`). Verrouillé, `disabled` lui retire aussi le focus.
		if(($attributes['href'] ?? NULL) !== NULL) {
			$tag = 'a';
			$open = '<a '.attrs($attributes);
		} else {
			$tag = 'button';
			$open = '<button type="button"'.($isDisabled ? ' disabled' : '').' '.attrs($attributes);
		}

		// Des `<span>` et non des `<div>` : un bouton n'admet que du contenu phrastique.
		$h = $open.' class="'.$class.' '.($on ? 'field-switch-on' : 'field-switch-off').'">';
			$h .= '<span class="field-switch-circle"></span>';
			$h .= '<span class="field-switch-text">';
				// Les deux libellés, même verrouillé : la boîte se mesure sur le plus long, et la
				// translation de `field-switch-off` sortirait un libellé seul hors du cadre rogné.
				$h .= '<span>'.$textOn.'</span>';
				$h .= '<span>'.$textOff.'</span>';
			$h .= '</span>';
		$h .= '</'.$tag.'>';

		return $h;

	}

	/**
	 * Le paquet a-t-il ses messages : le message vient de l'adresse (`?success=`, `?error=`), et un paquet
	 * sans AlertUi ne doit pas faire tomber la page. La classe s'écrit chez l'appelant, comme dans
	 * `JavascriptInstruction::success()`, pour que l'appel `$class::…()` se lise sur place.
	 */
	private static function hasAlert(string $package): bool {
		return (\Package::exists($package) and class_exists('\\'.$package.'\AlertUi'));
	}

	/**
	 * Display a success message
	 *
	 * @param string $message
	 */
	public static function success(string $message): string {

		$text = '';

		if(str_contains($message, '\\')) {

			[$package, $fqn] = explode('\\', $message, 2);

			$class = '\\'.$package.'\AlertUi';

			if(self::hasAlert($package)) {
				$text = $class::getSuccess($fqn) ?? '';
			}

		}

		return $text;

	}

	/**
	 * Display an error message
	 *
	 * @param string $message
	 * @param array $options Options to help display
	 */
	public static function error(string $message, array $options = []): string {

		$text = '';

		if(str_contains($message, '\\')) {

			[$package, $fqn] = explode('\\', $message, 2);

			$class = '\\'.$package.'\AlertUi';

			if(self::hasAlert($package)) {

				$output = $class::getError($fqn, $options);

				if(is_closure($output)) {
					$text = $output();
				} else {
					$text = $output ?? '';
				}

			}

		}

		return $text;

	}


	/**
	 * Creates a numeric pagination for "?page=X", or "?<argument>=X"
	 *
	 * @param string $url URL of the paginated list
	 * @param ?string $ajaxClass Ajax.Query class that loads the page in place, for an ajax pagination
	 * @param string $argument URL argument carrying the page, for a screen with two paginated lists
	 *
	 */
	public static function pagination(int $currentPage, float $nPage, string $url = LIME_REQUEST, ?string $ajaxClass = NULL, string $argument = 'page'): string {

		$nPage = (int)ceil($nPage);

		if($nPage <= 1) {
			return '';
		}

		$url = HttpUi::setArgument($url, $argument, '{page}', FALSE);

		$range = 10;
		$rangeStart = max(0, $currentPage - $range / 2);
		$rangeEnd = min($nPage, $rangeStart + $range);

		$form = new FormUi();

		$h = '<div class="pagination-wrapper">';

			$h .= '<ul class="pagination">';

				if($currentPage > 0) {

					$h .= '<li>
						<a class="btn btn-outline-primary" '.self::getPaginationUrl($url, 0, $ajaxClass).' data-page="0" aria-label="'.s("Début").'">
						<span>&laquo;</span>
						</a>
					</li>';

				}

				for($i = $rangeStart; $i < $rangeEnd; $i++) {
					$h .= '<li><a class="btn btn-outline-primary'.($i === $currentPage ? ' btn-chosen' : '').'" '.self::getPaginationUrl($url, $i, $ajaxClass).' data-page="'.$i.'">'.($i + 1).'</a></li>';
				}

				if($currentPage !== $nPage - 1) {

					$h .= '<li>
						<a class="btn btn-outline-primary" '.self::getPaginationUrl($url, $nPage - 1, $ajaxClass).' data-page="'.($nPage - 1).'" aria-label="'.s("Fin").'">
						<span>&raquo;</span>
						</a>
					</li>';

				}

			$h .= '</ul>';

			$h .= $form->open(NULL, [
				'onsubmit' => 'Lime.Pagination.form(\''.$url.'\', this'.($ajaxClass === NULL ? '' : ', \''.$ajaxClass.'\'').');'
			]);
				$h .= $form->inputGroup(
					$form->number("page", "", ["placeholder" => s("Aller à..."), 'min' => 1, 'max' => $nPage, 'class' => 'pagination-goto', 'style' => 'width: 75px']).
					$form->submit(s("Ok"))
				);
			$h .= $form->close();

		$h .= '</div>';

		return $h;
	}

	protected static function getPaginationUrl(string $url, $page, ?string $ajaxClass = NULL) {

		$selectedUrl = str_replace('{page}', $page, $url);

		if($ajaxClass === NULL) {
			return 'href="'.$selectedUrl.'"';
		} else {
			return 'href="'.$selectedUrl.'" data-ajax="'.$selectedUrl.'" data-ajax-method="get" data-ajax-class="'.$ajaxClass.'"';
		}

	}

	/**
	 * Un texte libre saisi par l'utilisateur, avec ses retours à la ligne. Échapper avant nl2br() : dans
	 * l'autre ordre, les <br /> seraient échappés avec le texte. NULL rend une chaîne vide, comme
	 * `encode()`, pour qu'une colonne nullable se passe telle quelle.
	 */
	public static function multiline(?string $text): string {

		return nl2br(encode($text));

	}

	/**
	 * Un texte libre comme multiline(), qui peut aussi passer à la ligne après chaque barre oblique : des
	 * noms joints par « / » sans espace n'ont sinon aucun point de coupure, et une colonne étroite les coupe
	 * en plein mot. `<wbr>` se pose après encode(), qui ne produit aucune barre oblique, et avant nl2br(),
	 * dont le `<br />` en porte une.
	 */
	public static function breakable(?string $text): string {

		return nl2br(str_replace('/', '/<wbr>', encode($text)));

	}

	/**
	 * Un texte dont aucun mot ne se sépare de son voisin en fin de ligne, une quantité et son unité par
	 * exemple : chaque espace devient une espace insécable. Le texte n'est pas échappé.
	 */
	public static function nonBreaking(string $text): string {

		return str_replace(' ', "\u{a0}", $text);

	}

	/**
	 * Le contenu d'une cellule dont la valeur manque ou qu'on ne peut pas montrer (non saisie, masquée sous un
	 * plancher), un tiret cadratin grisé par util-none. Une valeur sans objet, qu'une date n'a pas ou qu'un
	 * événement n'a pas encore produite, laisse sa cellule vide, et une saisie qui vaut zéro s'écrit zéro. Dans
	 * une saisie rapide, l'enveloppe util-quick que Data::quick() pose pour qui peut modifier lui donne l'encre
	 * du lien et le pointillé dès le repos (reboot.css), car un clic l'ouvre en saisie. Ce tiret est ici un
	 * glyphe d'interface, la marque d'une case vide, et non la ponctuation d'une phrase rédigée, que la règle de
	 * rédaction lui interdit. Restent vides aussi les cases d'un formulaire officiel, la colonne des actions et
	 * celle de la sélection. Le mot qui dit pourquoi une valeur manque, comme « non connu », garde util-empty.
	 */
	public static function none(): string {

		return '<span class="util-none">—</span>';

	}

	/**
	 * Le bouton qui copie dans le presse-papiers le texte de l'élément que désigne $selector, puis dit
	 * $message par une pastille et change son icône en coche pendant deux secondes (doCopy(), lime.js).
	 * Le libellé reste, et avec lui la largeur. Sans icône, ou posé dans un menu (`dropdown-list`), qui
	 * se referme au clic, l'élément ne change pas et la pastille seule confirme. Un $message vide
	 * n'ouvre pas de pastille, pour un bouton réduit à son icône. Les attributs sont échappés ; $label
	 * reste du HTML, venu de s().
	 *
	 * L'élément porte `data-copy-selector`, que lit un écouteur posé sur window en capture (lime.js) : la
	 * copie part avant tout geste délégué du même clic, la confirmation de `data-confirm` puis l'envoi de
	 * `data-ajax` compris, qui arrête la propagation.
	 *
	 * $tag vaut `span` dans une bannière qui n'a pas de lien, et `pre` quand l'élément qui copie est le
	 * code copié lui-même. $attributes se pose sur l'élément : son id, ou un data-ajax quand le même clic
	 * poste aussi, le presse-papiers ne s'écrivant que dans un geste ; sa clé class s'ajoute à $class.
	 */
	public static function copy(string $selector, string $message, string $label, string $class = 'btn btn-outline-primary', bool $icon = TRUE, string $tag = 'a', array $attributes = []): string {

		if(in_array($tag, ['a', 'span', 'pre'], TRUE) === FALSE) {
			throw new \Exception('Unknown tag '.$tag);
		}

		if(isset($attributes['class'])) {
			$class .= ' '.$attributes['class'];
			unset($attributes['class']);
		}

		return '<'.$tag.' data-copy-selector="'.encode($selector).'" data-message="'.encode($message).'" class="'.encode($class).'"'.($attributes === [] ? '' : ' '.attrs($attributes)).'>'.($icon ? \Asset::icon('clipboard').' ' : '').$label.'</'.$tag.'>';

	}

	public static function pc(int|float $number, int $precision = 0, bool $fixed = FALSE): string {

		// Au plus $precision décimales, aucune si la valeur arrondie est entière : pc(50.0, 1) rend « 50 % ».
		// $fixed les écrit toutes, pour qu'une colonne de taux aligne ses virgules : pc(50.0, 2, fixed: TRUE) rend « 50,00 % ».
		$numberFormatter = self::getFormatter(\NumberFormatter::DECIMAL);
		$numberFormatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $precision);

		if($fixed) {
			$numberFormatter->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $precision);
		}

		$value = round($number, $precision);

		// Un zéro exact n'est pas une part minuscule : « < 1 % » y ferait croire qu'il y a quelque chose
		if($number == 0) {
			$value = $numberFormatter->format(0);
		} else if($value === 0.0) {
			$value = '&lt; '.$numberFormatter->format(1 / pow(10, $precision));
		} else {
			$value = $numberFormatter->format($value);
		}

		return '<span style="white-space: nowrap">'.s("{value} %", $value).'</span>';

	}

	public static function money(float $number, string $currency = 'EUR', ?int $precision = NULL, ?int $dynamic = NULL): string {

		if($precision === NULL) {

			$precision = 2;
			$dynamic = 4;

		}

		$dynamic ??= $precision;

		$string = (string)$number;
		$decimal = max($precision, min($dynamic, str_contains($string, '.') ? (strlen($string) - strpos($string, '.') - 1) : 0));

		$numberFormatter = self::getFormatter(\NumberFormatter::CURRENCY);
		$numberFormatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimal);
		// NumberFormatter arrondit au pair par défaut, et 1 240,50 € s'écrirait « 1 240 € » à l'euro. Un
		// montant affiché s'arrondit au commercial, comme round() et l'arrondi fiscal à l'euro.
		$numberFormatter->setAttribute(\NumberFormatter::ROUNDING_MODE, \NumberFormatter::ROUND_HALFUP);

		return $numberFormatter->formatCurrency(self::unsignedZero($number, $decimal), $currency);

	}

	public static function number(int|float|null $number, int|string|null $precision = 'auto'): ?string {

		if($number === NULL) {
			return NULL;
		}

		if($precision === 'auto') {
			$precision = is_int($number) ? 0 : 2;
		}

		$numberFormatter = self::getFormatter(\NumberFormatter::DECIMAL);

		if($precision !== NULL) {

			$numberFormatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $precision);
			$formattedNumber = round($number, $precision);

		} else {
			$formattedNumber = $number;
		}

		// Le zéro se juge à l'arrondi d'ICU, au pair, sur les décimales qu'il écrit : trois au plus sans précision. Avec
		// une précision, round() a déjà arrondi le nombre et le mode ne change rien
		return $numberFormatter->format(self::unsignedZero($formattedNumber, $numberFormatter->getAttribute(\NumberFormatter::MAX_FRACTION_DIGITS), PHP_ROUND_HALF_EVEN));

	}

	/**
	 * Un nombre que l'arrondi aux décimales affichées ramène à zéro s'écrit sans signe, ce que le formateur ne fait pas :
	 * il écrit « -0,00 » pour -0.0 comme pour -0,004 au centime, et une facture ou un document comptable le lirait comme
	 * une dette. Un cumul qui solde exactement une base laisse un epsilon négatif, et un compte de reprises à -0,40 €
	 * sortait « -0 € » à l'euro. $mode est l'arrondi du formateur qui écrit ensuite le nombre.
	 */
	private static function unsignedZero(int|float $number, int $decimals, int $mode = PHP_ROUND_HALF_UP): int|float {
		return (round($number, $decimals, $mode) == 0) ? 0 : $number;
	}

	/**
	 * Le formateur de la langue, l'espace insécable U+00A0 entre les milliers d'un nombre comme d'un montant. Le français
	 * d'ICU y met l'espace fine insécable U+202F, qui mesure 1,59 px en DM Sans à 12 px et disparaît derrière un « 1 » :
	 * « 1 411 » s'y lit « 1411 ». Une langue qui sépare ses milliers par un autre signe, la virgule de l'anglais, le garde.
	 */
	private static function getFormatter(int $style): \NumberFormatter {

		$numberFormatter = new \NumberFormatter(\L::getLang(), $style);

		foreach([\NumberFormatter::GROUPING_SEPARATOR_SYMBOL, \NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL] as $symbol) {

			if($numberFormatter->getSymbol($symbol) === "\u{202F}") {
				$numberFormatter->setSymbol($symbol, "\u{00A0}");
			}

		}

		return $numberFormatter;

	}

	/**
	 * Le poids d'un fichier, en kilooctets sous le mégaoctet, en mégaoctets à une décimale au-delà.
	 * Une chaîne est prise pour le nombre de mégaoctets déjà écrit : le navigateur reçoit ainsi une
	 * phrase avec `{size}` à la place du nombre, qu'il remplace par le poids du fichier qu'il refuse.
	 */
	public static function size(int|string $size): string {

		if(is_string($size)) {
			return s("{value}\u{00A0}Mo", $size);
		}

		if($size < 1024 * 1024) {
			return s("{value}\u{00A0}Ko", max(1, (int)round($size / 1024)));
		}

		return s("{value}\u{00A0}Mo", self::number(round($size / 1024 / 1024, 1), NULL));

	}

	public static function csvNumber(int|float|null $number, ?int $precision = NULL): ?string {

		if($number === NULL) {
			return NULL;
		}

		$precision ??= is_int($number) ? 0 : 2;

		return str_replace('.', ',', round($number, $precision));

	}

}
?>
