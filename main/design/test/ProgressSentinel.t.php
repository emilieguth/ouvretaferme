<?php
namespace design;

/**
 * Test-sentinelle : une piste découpée en parts s'écrit par `\main\DesignUi::getProgress()`, jamais par un
 * `util-progress`, une `util-progress-part`, une `util-progress-marked` ou un `util-progress-marker` écrits à la
 * main. La fonction calcule une fois la largeur de chaque part et sa couleur : une pose à la main refait l'arrondi
 * et la borne à sa façon.
 *
 * La part hachurée (`util-progress-part-missing`) et la piste marquée (`util-progress-strong`) passent par les
 * arguments de la fonction : écrites seules dans une chaîne, sans la piste ni la part, elles ne sont pas relevées.
 *
 * La page du design system reste hors du relevé (`EXCLUDED` du socle) : ses annotations et son index nomment les
 * classes du composant dans le texte, que le motif ne sépare pas d'une pose.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`.
 *
 * Une seconde règle relève la barre écrite sans la classe du composant : une chaîne qui ouvre un `style="width: `,
 * ou un style qui finit par lui, suivie sur la même ligne d'une chaîne qui commence par `%`. Une ligne qui nomme une
 * classe `util-` est laissée aux règles de son composant. Elle ne voit pas une largeur calculée en dehors de la ligne
 * (`'width: '.$width` avec le `%` dans `$width`), une colonne de tableau (`<col>`), dont la largeur n'est pas suivie
 * d'un `%` écrit à part, ni une plage placée par `left` et `width`, qui n'est pas une piste.
 *
 * Lancement : dev/test package=design file=ProgressSentinel
 */
class ProgressSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'progressHandWritten';

	const WORD = 'util-progress';

	const PATTERN = '/(?<![\w.-])util-progress(?:-part|-marked|-marker|-strong)?(?![\w-])/';

	const MESSAGE = 'piste util-progress écrite à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getProgress($parts, $total, $marker, $strong, $attributes), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas)';

	const HAND_WRITTEN = [
		// La part à la couleur de l'AMAP (amap-review-part), qu'aucun jeton du socle ne porte
		'commercialisation/amap/ui/Review.u.php' => 1,
		// La part au-delà du prix (composition-gauge-over), à la teinte claire du package, que composition.js
		// redimensionne avec la part en deçà
		'commercialisation/selling/ui/Composition.u.php' => 3,
		// La piste d'une util-share-range-track, dont shareRange.js retrouve les deux parts par leur rang, même à 0 % :
		// une part nulle ne peut pas y manquer
		'main/main/ui/ShareRange.u.php' => 3,
		// Les deux parts diluées de moitié du prévisionnel (forecast-parts-segment), que forecast.css retrouve par leur
		// classe, et un repère sans l'unité d'une part, posé entre elles
		'production/plant/ui/Forecast.u.php' => 5,
		// Les justificatifs acceptés à la teinte du package (aid-justified), qui sert aussi la légende et un badge
		'production/aid/ui/Expected.u.php' => 3,
		// La part d'une conduite à la couleur de son mode (--conduct-mode), que la feuille du package pose sur la carte
		'production/plant/ui/Community.u.php' => 2,
	];

	const WIDTH_RULE = 'progressWidthHandWritten';

	const WIDTH_WORD = 'width: ';

	const WIDTH_PATTERN = '/style=\\\\?"(?:[^"]*;\\s*)?width: [\'"]?$/';

	const WIDTH_MESSAGE = 'barre écrite à la main par un style="width: …%" (le code fait foi : l\'écrire par \\main\\DesignUi::getProgress($parts, $total, $marker, $strong, $attributes), ou déclarer dans WIDTH_HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas)';

	const WIDTH_HAND_WRITTEN = [
		// Le filet de 3 px collé au bas de la tête d'un mois, une marque de carte et non une piste
		'accounting/preaccounting/ui/Preaccounting.u.php' => 1,
		// La part des particuliers et celle des professionnels, chacune avec son pour cent écrit dans la part, que
		// getProgress() ne prend pas
		'commercialisation/selling/ui/Analyze.u.php' => 4,
		// La réglette de la journée : la durée prévue et le temps fait superposés depuis 0, saisissable par planning.js
		'production/planning/ui/TimeWeek.u.php' => 2,
	];

	public function init() {

		parent::init();

		foreach($this->getPhpTokens([self::WIDTH_WORD]) as $file => $tokens) {

			if(self::isRead($file)) {
				$this->addFound(self::WIDTH_RULE, $file, self::findWidthLines($tokens));
			}

		}

	}

	/**
	 * Les lignes où une chaîne ouvre une largeur de style qu'une chaîne suivante de la ligne referme par `%`, hors des lignes qui
	 * nomment une classe `util-`.
	 *
	 * @return int[]
	 */
	private static function findWidthLines(array $tokens): array {

		$strings = [];

		foreach($tokens as [$type, $text, $line]) {

			if($type === T_CONSTANT_ENCAPSED_STRING or $type === T_ENCAPSED_AND_WHITESPACE) {
				$strings[$line][] = $text;
			}

		}

		$lines = [];

		foreach($strings as $line => $texts) {

			if(preg_match('/(?<![\w.-])util-/', implode(' ', $texts)) === 1) {
				continue;
			}

			foreach($texts as $position => $text) {

				if(preg_match(self::WIDTH_PATTERN, $text) !== 1) {
					continue;
				}

				foreach(array_slice($texts, $position + 1) as $next) {

					if(preg_match('/^[\'"]?%/', $next) === 1) {
						$lines[] = $line;
						break 2;
					}

				}

			}

		}

		return $lines;

	}

	public function testDetector(): void {

		$this->assertEquals([3, 4, 5, 6, 7, 8, 9], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = \main\DesignUi::getProgress([[$done, 'success'], [$late, 'danger']], $total);
			$h .= '<div class="util-progress">';
			$h .= '<div class="util-progress-part bg-success" style="width: '.$width.'%"></div>';
			$h .= "<span class=\"util-progress {$class}\">";
			$h .= '<div class="util-progress-marked forecast-parts-bar">';
			$h .= '<i class="util-progress-marker" style="left: '.$left.'%"></i>';
			$h .= '<div class="util-progress util-progress-strong">';
			$h .= '<div class="util-progress util-share-bar">';
			$h .= '<span class="util-progress-part-missing"></span>';
			$t->qs('#planning-time-tasks-day .util-progress-part');
			$h .= '<div class="util-share-range-track">';
			// <div class="util-progress">
			PHP), self::PATTERN));

	}

	public function testWidthDetector(): void {

		$this->assertEquals([2, 3, 4, 5], self::findWidthLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h .= '<div style="width: '.$percent.'%"></div>';
			$h .= '<span class="bar"><i style="width: '.$bar.'%; background-color: red"></i></span>';
			$h .= '<span class="lane" style="width: '.self::getPercent($day['working']).'%"></span>';
			$h .= "<span style=\"width: {$share}%\"></span>";
			$h .= '<span style="left: '.$left.'%; width: '.$width.'%"></span>';
			$h .= '<col style="width: '.($hasPrevious ? '18%' : '23%').'" />';
			$h .= '<div class="banner" style="width: '.$width.'; max-width: 100%"></div>';
			$h .= '<div class="util-progress-part '.$color.'" style="width: '.$value.'%"></div>';
			$h .= '<div style="width: 10rem">';
			// $h .= '<div style="width: '.$percent.'%"></div>';
			PHP)));

	}

	public function testWidthHandWritten(): void {
		$this->assertRatchet(self::WIDTH_RULE, self::WIDTH_HAND_WRITTEN, self::WIDTH_MESSAGE);
	}

}
?>
