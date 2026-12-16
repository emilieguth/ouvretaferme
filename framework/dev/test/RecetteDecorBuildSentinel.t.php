<?php
namespace dev;

/**
 * Un décor de recette monte ce que l'utilisateur verra, et donc ce que le produit peut produire.
 * Il écrit par les Lib, `build()` compris, et jamais par `Xxx::model()->insert()` ni `->update()`,
 * qui posent une valeur que la fiche refuserait.
 *
 * Une session qui recette un écran prend son décor pour un cas réel et code dessus. Le 2026-10-28,
 * `preaccounting/configure/importMonthRecette` a posé sur deux clients un compte d'autoconsommation
 * que `Customer.e.php` refuse (étape `associate`, `CustomerLib::acceptSelfConsumptionAccount()`),
 * par un `Customer::model()->update()` dont le commentaire disait vouloir ce refus. Le bout suivant
 * a écrit un message, une branche d'étape et deux tests pour ce cas, que la recette du 2026-10-30
 * a fait retirer : le cas ne doit pas se produire.
 *
 * La règle : un état que `build()` refuse n'entre dans un décor que si le produit le produit par
 * un autre chemin, et ce chemin se déclare dans DECLARED avec son fichier et sa ligne. S'il en a
 * un, la correction attendue est une garde à la source, pas un écran qui le traite. Un état qu'un
 * service extérieur produit (une connexion OAuth) se déclare de même, avec ce qui l'empêche de
 * passer par un Lib.
 *
 * Une seconde règle tient le compte que le décor emprunte. Un décor qui lit son compte en argument
 * (`GET('user', …)`) appelle `\structure\FixtureLib::assertRecetteUser()` avant d'écrire : les
 * tests comptent les adhésions, les vues et les rôles des comptes `decor.%`, et une recette qui en
 * prend un rend leurs rouges inattribuables. La garde protège aussi les décors que git ne suit pas,
 * que cette sentinelle ne lit pas ; la sentinelle s'assure qu'un décor suivi ne l'oublie pas.
 *
 * Ce qu'elle ne voit pas : un décor que git ne suit pas, que `SentinelLib::getFiles()` ne lit pas
 * (le skill `recette` demande de l'ajouter à l'index dès sa création), et une écriture directe
 * tenue dans un Lib que le décor appelle.
 *
 * Lancement : dev/test package=dev file=RecetteDecorBuildSentinel
 */
class RecetteDecorBuildSentinelTest extends SentinelTest {

	const RULE = 'recetteDecorWithoutBuild';

	const RULE_USER = 'recetteUserWithoutGuard';

	/**
	 * L'existant au 2026-10-30, par fichier et en nombre, chacun avec ce qui le produit hors des Lib.
	 */
	const DECLARED = [];

	/**
	 * L'existant au 2026-11-12, écrit avant la garde : chacun lit `user=` sans l'appeler. Pas repris,
	 * la garde s'ajoute quand le décor se rouvre.
	 */
	const DECLARED_USER = [
		'accounting/asset/page/configure/fiscalDisposalRecette.p.php' => 1,
		'accounting/asset/page/configure/lossRecette.p.php' => 1,
		'accounting/asset/page/configure/repriseModificationRecette.p.php' => 1,
		'accounting/asset/page/configure/vatReversalRecette.p.php' => 1,
		'accounting/taxReturn/page/configure/lot2143B2Recette.p.php' => 1,
		'accounting/taxReturn/page/configure/lot2143B3Recette.p.php' => 1,
		'accounting/taxReturn/page/configure/lot2143B4Recette.p.php' => 1,
		'accounting/taxReturn/page/configure/lot2143B5DepositRecette.p.php' => 1,
		'accounting/taxReturn/page/configure/lot2143B5Recette.p.php' => 1,
		'commercialisation/selling/page/configure/lot2Recette.p.php' => 1,
		'production/toolbox/page/configure/carnetRecette.p.php' => 1,
		'production/toolbox/page/configure/droitsRecette.p.php' => 1,
		'production/toolbox/page/configure/eauRecette.p.php' => 1,
	];

	public function init(): void {

		foreach($this->getPhpTokens(['model', "GET('user'"]) as $file => $tokens) {

			if(self::isDecor($file) === FALSE) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::scan($tokens));
			$this->addFound(self::RULE_USER, $file, self::scanUser($tokens));

		}

	}

	public function testDecorWritesThroughLib(): void {

		$this->assertRatchet(self::RULE, self::DECLARED, 'décor de recette qui écrit sans build(), donc un état que le produit refuse : passer par le Lib du module, ou déclarer dans DECLARED le chemin du produit qui produit cet état, en fichier:ligne');

	}

	public function testDecorGuardsItsUser(): void {

		$this->assertRatchet(self::RULE_USER, self::DECLARED_USER, 'décor de recette qui lit user= sans écarter les comptes du décor : appeler \\structure\\FixtureLib::assertRecetteUser($eUser) juste après avoir chargé le compte, avant toute écriture');

	}

	public function testScanUserFindsUnguardedReads(): void {

		$tokens = SentinelLib::getTokens('<?php
			$eUser = \user\UserLib::getById(GET(\'user\', \'int\'), \user\User::getSelection());
		');

		$this->assertEquals([2], self::scanUser($tokens));

		$tokens = SentinelLib::getTokens('<?php
			$eUser = \user\UserLib::getById(GET(\'user\', \'int\'), \user\User::getSelection());
			\structure\FixtureLib::assertRecetteUser($eUser);
		');

		$this->assertEquals([], self::scanUser($tokens));

	}

	public function testScanFindsDirectWrites(): void {

		$tokens = SentinelLib::getTokens('<?php
			\plant\Plant::model()->update($ePlant, $ePlant->extracts(["cycle"]));
			\series\Series::model()
				->insert($eSeries);
			\plant\PlantLib::update($ePlant, ["cycle"]);
			$ePlant = \plant\Plant::model()->select("id")->whereId(1)->get();
			$ePlant->update();
		');

		$this->assertEquals([2, 3], self::scan($tokens));

	}

	public function testIsDecor(): void {

		$this->assertTrue(self::isDecor('accounting/preaccounting/page/configure/importMonthRecette.p.php'));
		$this->assertFalse(self::isDecor('production/aid/page/configure/largesT13.p.php'));
		$this->assertFalse(self::isDecor('production/plant/page/recette.p.php'));

	}

	private static function isDecor(string $file): bool {
		return (str_contains($file, '/page/configure/') and str_ends_with($file, 'Recette.p.php'));
	}

	/**
	 * Les lignes qui lisent `GET('user'`, quand le fichier n'appelle nulle part la garde.
	 *
	 * @return int[]
	 */
	private static function scanUser(array $tokens): array {

		$lines = [];

		foreach($tokens as $index => $token) {

			if($token[0] !== T_STRING) {
				continue;
			}

			if($token[1] === 'assertRecetteUser') {
				return [];
			}

			if(
				$token[1] === 'GET' and
				($tokens[$index + 1][1] ?? NULL) === '(' and
				($tokens[$index + 2][0] ?? NULL) === T_CONSTANT_ENCAPSED_STRING and
				in_array($tokens[$index + 2][1], ["'user'", '"user"'], TRUE)
			) {
				$lines[] = $token[2];
			}

		}

		return $lines;

	}

	/**
	 * Les lignes des `Xxx::model()` dont l'instruction se termine par un `->insert(` ou un `->update(`.
	 *
	 * @return int[]
	 */
	private static function scan(array $tokens): array {

		$lines = [];

		foreach($tokens as $index => $token) {

			if($token[0] !== T_STRING or $token[1] !== 'model' or ($tokens[$index - 1][0] ?? NULL) !== T_DOUBLE_COLON) {
				continue;
			}

			for($next = $index + 1; isset($tokens[$next]) and $tokens[$next][1] !== ';'; $next++) {

				if(
					$tokens[$next][0] === T_STRING and
					in_array($tokens[$next][1], ['insert', 'update'], TRUE) and
					($tokens[$next - 1][0] ?? NULL) === T_OBJECT_OPERATOR
				) {
					$lines[] = $token[2];
					break;
				}

			}

		}

		return $lines;

	}

}
