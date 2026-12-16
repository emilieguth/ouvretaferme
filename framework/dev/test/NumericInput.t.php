<?php
namespace dev;

/**
 * Une saisie numérique se lit entière ou se refuse, aux deux portes par lesquelles elle entre :
 * les lecteurs typés (`POST()`, `GET()`, `INPUT()`, qui passent par `var_filter()`, et leurs
 * homonymes d'élément, `Xxx::POST()`) et `build()`.
 *
 * Avant ce test, le cast de PHP tronquait sans échec : `POST('id', '?int')` rendait 7 pour « 7abc »,
 * et `POST('a', 'float')` 6.0 pour « 6,5 ». La porte de `build()` refusait déjà les saisies
 * illisibles depuis `595440def` ; la table la fixe ici aussi, pour qu'elle le reste.
 *
 * Les deux portes ne lisent pas l'entier de la même façon, et c'est voulu : `build()` connait le type
 * de la colonne, distingue l'identifiant de la quantité et refuse par son FailWatch, donc « 1 000 »
 * y vaut 1000 ; un lecteur typé ne sait rien de ce qu'il lit et n'a que son défaut pour refuser,
 * donc seul son float se normalise et « 1 000 » n'y est pas un entier.
 *
 * Elles ne lisent pas non plus la notation scientifique de la même façon : un lecteur typé refuse
 * « 1e3 », que `build()` lit 1000 sur une colonne décimale, son cast jugeant la chaîne par
 * `is_numeric()`. La table fixe l'écart pour qu'il ne change pas sans qu'on le décide.
 *
 * Aucun de ces tests ne touche la base : `build()` ne fait que valider et poser la valeur.
 *
 * Lancement : dev/test package=dev file=NumericInput
 */
class NumericInputTest extends \Test {

	private array $postSaved = [];
	private array $getSaved = [];

	public function setUp(): void {
		$this->postSaved = $_POST;
		$this->getSaved = $_GET;
	}

	public function tearDown(): void {
		$_POST = $this->postSaved;
		$_GET = $this->getSaved;
	}

	private function post(string $value, string $cast, mixed $default = NULL): mixed {

		$_POST['numericInput'] = $value;

		return POST('numericInput', $cast, $default);

	}

	/**
	 * Construit `$property` sur un élément neuf, et rend la valeur posée, ou FALSE si `build()` refuse.
	 */
	private function build(\Element $e, string $property, mixed $value): mixed {

		$fw = new \FailWatch();
		$e->build([$property], [$property => $value]);

		return $fw->ok() ? $e[$property] : FALSE;

	}

	public function testTypedIntegerReadsDigitsOnly(): void {

		$this->assertEquals(7, $this->post('7', '?int'), '« 7 » se lit 7');
		$this->assertEquals(7, $this->post(' 7 ', '?int'), 'les espaces qui encadrent un entier ne le changent pas');
		$this->assertEquals(-7, $this->post('-7', '?int'), 'un entier négatif se lit');

		$this->assertEquals(NULL, $this->post('7abc', '?int'), '« 7abc » ne désigne pas 7 : un identifiant voisin existe toujours');
		$this->assertEquals(NULL, $this->post('abc', '?int'), '« abc » se lit NULL et non 0');
		$this->assertEquals(NULL, $this->post('6,5', '?int'), 'un entier ne se lit pas dans « 6,5 »');
		$this->assertEquals(NULL, $this->post('6.5', '?int'), '« 6.5 » ne se tronque pas en 6');
		$this->assertEquals(NULL, $this->post('1 000', '?int'), 'un lecteur typé ne normalise pas un entier, qui peut être un identifiant');
		$this->assertEquals(NULL, $this->post('12e0', '?int'), 'une notation scientifique n\'est pas un entier');
		$this->assertEquals(NULL, $this->post('92233720368547758070', '?int'), 'un entier trop grand ne se ramène pas à PHP_INT_MAX');
		$this->assertEquals(PHP_INT_MAX, $this->post((string)PHP_INT_MAX, '?int'), 'le plus grand entier se lit');
		$this->assertEquals(PHP_INT_MIN, $this->post((string)PHP_INT_MIN, '?int'), 'le plus petit aussi');
		$this->assertEquals(NULL, var_filter(1e20, '?int'), 'un nombre d\'un corps JSON trop grand ne devient pas un autre entier');
		$this->assertEquals(12, var_filter(12.0, '?int'), 'le 12.0 d\'un corps JSON reste 12');
		$this->assertFalse(\ModuleModel::isCastable('int', '92233720368547758070'), 'build() le refuse aussi');
		$this->assertFalse(\ModuleModel::isCastable('int', 2 ** 63), 'build() refuse 2^63, que (int) ne représente pas');
		$this->assertTrue(\ModuleModel::isCastable('int', -2 ** 63), 'la borne basse, PHP_INT_MIN, reste un entier');

		$this->assertEquals(0, $this->post('7abc', 'int'), 'sans type nullable, une saisie illisible rend le défaut du type');
		$this->assertEquals(5, $this->post('7abc', 'int', 5), 'une saisie illisible rend le défaut de l\'appel');
		$this->assertEquals('7abc', $this->post('7abc', 'int', fn($value) => $value), 'un défaut calculé reçoit la saisie telle qu\'elle est arrivée');

		$_POST['numericInput'] = ['7'];
		$this->assertEquals(NULL, POST('numericInput', '?int'), 'un tableau n\'est pas un entier');

	}

	/**
	 * La chaîne vide garde son comportement d'avant : NULL sur un type nullable, le cast sinon.
	 */
	public function testTypedEmptyStringKeepsItsCast(): void {

		$this->assertEquals(NULL, $this->post('', '?int'), 'une chaîne vide se lit NULL sur un type nullable');
		$this->assertEquals(0, $this->post('', 'int'), 'une chaîne vide se lit 0 sur un entier');
		$this->assertEquals(0, $this->post('', 'int', 5), 'une chaîne vide n\'est pas une saisie absente : elle ne prend pas le défaut');
		$this->assertEquals(0.0, $this->post('', 'float'), 'une chaîne vide se lit 0.0 sur un float');

	}

	public function testTypedFloatNormalizesFrenchWriting(): void {

		$this->assertEquals(6.5, $this->post('6,5', '?float'), '« 6,5 » se lit 6,5 et non 6');
		$this->assertEquals(6.5, $this->post('6.5', '?float'), '« 6.5 » se lit 6,5');
		$this->assertEquals(1000.0, $this->post('1 000', '?float'), 'l\'espace des milliers se retire');
		$this->assertEquals(1000.5, $this->post('1 000,50', '?float'), 'espace des milliers et virgule décimale ensemble');
		$this->assertEquals(1000.5, $this->post("1\u{202F}000,50", '?float'), 'l\'insécable fine du français se retire comme l\'espace');
		$this->assertEquals(0.5, $this->post('.5', '?float'), '« .5 », qu\'un champ number poste, se lit 0,5');
		$this->assertEquals(6.0, $this->post('6.', '?float'), '« 6. » se lit 6');
		$this->assertEquals(7.0, $this->post('7', '?float'), '« 7 » se lit 7');

		$this->assertEquals(NULL, $this->post('12abc', '?float'), '« 12abc » ne se tronque pas en 12');
		$this->assertEquals(NULL, $this->post('1e400', '?float'), '« 1e400 » ne devient pas l\'infini');
		$this->assertEquals(NULL, $this->post('1e3', '?float'), 'une notation scientifique n\'est pas une saisie en chiffres');
		$this->assertEquals(NULL, $this->post('12 5', '?float'), 'une espace hors des milliers laisse la saisie illisible');
		$this->assertEquals(NULL, $this->post('1,2,3', '?float'), 'deux virgules laissent la saisie illisible');

	}

	public function testTypedReadersShareTheRule(): void {

		$_GET['numericInput'] = '7abc';
		$this->assertEquals(NULL, GET('numericInput', '?int'), 'GET() lit comme POST()');

		$_GET['numericInput'] = '6,5';
		$this->assertEquals(6.5, GET('numericInput', '?float'), 'GET() normalise comme POST()');

		$this->assertEquals(NULL, var_filter('7abc', '?int'), 'var_filter() appelé directement lit de même');
		$this->assertEquals(7, var_filter(7, '?int'), 'un entier déjà converti passe');
		$this->assertEquals(7, var_filter(7.0, '?int'), 'un float entier passe pour un entier, comme 3.0 d\'un corps json');
		$this->assertEquals(NULL, var_filter(7.5, '?int'), 'un float décimal ne se tronque pas en entier');

	}

	/**
	 * Le lecteur d'élément connait la colonne : il normalise comme `build()`, et rend son défaut sur
	 * une saisie illisible.
	 */
	public function testElementReaderNormalizesByColumn(): void {

		$_GET['numericInput'] = '6,5';
		$this->assertEquals(6.5, \hr\Absence::GET('numericInput', 'duration'), 'une durée à la française se lit');

		$_GET['numericInput'] = '6abc';
		$this->assertEquals(NULL, \hr\Absence::GET('numericInput', 'duration'), 'une durée illisible rend le défaut');

		$_GET['numericInput'] = '6.25';
		$this->assertEquals(NULL, \toolbox\Rain::GET('numericInput', 'rain'), 'une décimale de plus que la colonne rend le défaut');

	}

	public function testBuildDecimal(): void {

		$cases = [
			['6,5', 6.5, '« 6,5 » se lit 6,5'],
			['1 000', 1000.0, '« 1 000 » se lit 1000'],
			['1 000,5', 1000.5, '« 1 000,5 » se lit 1000,5'],
			['.5', 0.5, '« .5 » se lit 0,5'],
			['6.', 6.0, '« 6. » se lit 6'],
			['7', 7.0, '« 7 » se lit 7'],
			[' 6,5 ', 6.5, 'les espaces autour du nombre se rognent'],
			['1e3', 1000.0, '« 1e3 » se lit 1000 par build(), à la différence d\'un lecteur typé'],
			['12abc', FALSE, '« 12abc » est refusé'],
			['abc', FALSE, '« abc » est refusé'],
			['1e400', FALSE, '« 1e400 » est refusé'],
			['12 5', FALSE, '« 12 5 » est refusé'],
		];

		// La durée d'une absence se borne à sa période (étape `tooLong`) : une période de plusieurs années laisse
		// passer chaque cas, que seule la lecture du nombre juge
		foreach($cases as [$value, $expected, $message]) {
			$this->assertEquals($expected, $this->build(new \hr\Absence(['from' => '2020-01-01', 'to' => '2026-12-31']), 'duration', $value), $message);
		}

	}

	public function testBuildInteger(): void {

		$this->assertEquals(1000, $this->build(new \mail\Contact(), 'sent', '1 000'), 'build() connait la colonne : « 1 000 » y est un entier');
		$this->assertEquals(7, $this->build(new \mail\Contact(), 'sent', '7'), '« 7 » se lit 7');
		$this->assertEquals(7, $this->build(new \mail\Contact(), 'sent', ' 7 '), 'les espaces autour de l\'entier se rognent');
		$this->assertFalse($this->build(new \mail\Contact(), 'sent', '6,5'), 'un entier n\'a aucune lecture juste de « 6,5 »');
		$this->assertFalse($this->build(new \mail\Contact(), 'sent', '7abc'), '« 7abc » est refusé');

	}

	/**
	 * Une décimale de plus que la colonne n'en garde se refuse, au lieu d'être arrondie en silence par
	 * MySQL : sur une colonne à une décimale, l'arrondi de « 6.25 » serait un chiffre faux que
	 * l'utilisateur a écrit lui-même.
	 */
	public function testBuildRefusesAnExtraDecimal(): void {

		$this->assertFalse($this->build(new \toolbox\Rain(), 'rain', '6.25'), '« 6.25 » est refusé sur une colonne à une décimale');
		$this->assertFalse($this->build(new \toolbox\Rain(), 'rain', '6,25'), '« 6,25 » aussi, la virgule étant normalisée avant le contrôle');
		$this->assertFalse($this->build(new \toolbox\Rain(), 'rain', 6.25), 'un float d\'un corps json aussi');
		$this->assertEquals(6.2, $this->build(new \toolbox\Rain(), 'rain', '6.2'), '« 6.2 » passe');
		$this->assertEquals(6.2, $this->build(new \toolbox\Rain(), 'rain', '6.20'), 'un zéro final n\'est pas une décimale');

	}

	public function testCheckJudgesTheScale(): void {

		$cents = ['decimal', 'digits' => 10, 'decimal' => 2, 'min' => -99999999.99, 'max' => 99999999.99];

		$this->assertTrue(\Filter::check($cents, 0.1 + 0.2), 'le résidu binaire d\'un calcul n\'est pas une décimale saisie');
		$this->assertTrue(\Filter::check($cents, 12345678.91), 'un grand montant garde ses deux décimales');
		$this->assertTrue(\Filter::check($cents, 1000.10 - 999.99), 'le résidu d\'une soustraction suit ses opérandes, pas son résultat');
		$this->assertTrue(\Filter::check($cents, array_sum(array_fill(0, 1000, 0.1))), 'une somme de mille dixièmes garde ses deux décimales');
		$this->assertFalse(\Filter::check($cents, 1.005), 'une troisième décimale se refuse sur un float');
		$this->assertFalse(\Filter::check($cents, '1.005'), 'et sur une chaîne');
		$this->assertTrue(\Filter::check($cents, '1.500'), 'un zéro final n\'est pas une décimale');
		$this->assertTrue(\Filter::check($cents, 3), 'un entier n\'a pas de décimale');
		$this->assertTrue(\Filter::check('decimal', '1.005'), 'un masque sans échelle ne juge pas l\'échelle');
		$this->assertTrue(\Filter::check('float32', '1.00005'), 'un float n\'a pas d\'échelle');

	}

	public function testNormalize(): void {

		$cases = [
			['float32', '1 000,50', '1000.50'],
			['float32', '6,5', '6.5'],
			['float32', ',5', '.5'],
			['float32', "1\u{A0}000", '1000'],
			['?float32', '6,5', '6.5'],
			[['decimal', 'digits' => 10, 'decimal' => 2], '1 000 000,25', '1000000.25'],
			['int32', '1 000', '1000'],
			['int32', '6,5', '6,5'],
			['serial32', '1 000', '1 000'],
			['float32', '12 5', '12 5'],
			['float32', '1,2,3', '1,2,3'],
			['float32', '1.000,5', '1.000,5'],
			['text8', '6,5', '6,5'],
		];

		foreach($cases as [$mask, $written, $expected]) {

			$value = $written;
			\Filter::normalize($mask, $value);

			$this->assertEquals($expected, $value, json_encode($mask).' ramène « '.$written.' » à « '.$expected.' »');

		}

		$value = 6.5;
		\Filter::normalize('float32', $value);
		$this->assertEquals(6.5, $value, 'un nombre déjà converti n\'est pas touché');

	}

}
?>
