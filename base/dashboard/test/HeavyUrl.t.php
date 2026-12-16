<?php
namespace dashboard;

/**
 * L'adresse d'un bloc en décalé se demande avant sa donnée : le socle pose l'emplacement, et son lien de
 * pied, avec `$data` à `NULL` (`DashboardLib::getEntry()`), la donnée n'arrivant qu'avec la route du
 * bloc. Un `getUrl()` qui lirait `$data` lèverait un avertissement à chaque accueil, écrit en dev
 * avant le doctype de la page, qui passe alors en mode quirks.
 *
 * Le membre connecté a tous les droits, `admin` et les analyses, pour que chaque branche d'un
 * `getUrl()` qui dépend du rôle soit celle qui lit le plus.
 *
 * Aucune base ouverte : la structure F1 ne sert qu'à nommer les adresses.
 *
 * Lancement : dev/test package=dashboard file=HeavyUrl
 */
class HeavyUrlTest extends \Test {

	const USER = 4000000001;

	private \user\User $eUserInitial;
	private mixed $cMemberOnlineInitial;

	public function init(): void {

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testAHeavyBlockNamesItsUrlWithoutData(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		$this->connect($eStructure);

		$this->assertTrue($eStructure->canAnalyzeCommercialisation(), 'le membre peut analyser les ventes');

		// Tout bloc lourd peut passer en décalé (`DashboardSetting::HEAVY`), même quand aucun ne l'est.
		$blocks = array_filter(DashboardLib::getBlocks(), fn(array $declaration) => $declaration['cost'] === DashboardSetting::HEAVY);

		$this->assertDiffer([], $blocks, 'au moins un bloc lourd est déclaré');

		foreach($blocks as $name => $declaration) {

			$this->assertDiffer('', DashboardLib::getPieceUrl($name, $eStructure, NULL), $name.' nomme son adresse sans donnée');

		}

	}

	private function connect(\structure\Structure $eStructure): void {

		$eUser = new \user\User(['id' => self::USER]);

		\user\ConnectionLib::setOnline($eUser);

		$views = [];

		foreach(\structure\Member::model()->getProperties() as $property) {
			if(str_starts_with($property, 'view')) {
				$views[$property] = \structure\Member::model()->getDefaultValue($property);
			}
		}

		$eMember = new \structure\Member([
			'structure' => $eStructure['id'],
			'role' => new \structure\Role([
				'admin' => TRUE,
				'accounting' => \structure\Role::FULL,
				'accountingAnalyze' => TRUE,
				'selling' => TRUE,
				'planning' => \structure\Role::FULL,
				'productionAnalyze' => TRUE,
				'productionObserve' => TRUE,
				'commercialisationAnalyze' => TRUE,
			]),
		] + $views);

		$property = self::getMemberCache();
		$cMember = $property->getValue();
		$cMember[$eUser['id']] = new \Collection([$eStructure['id'] => $eMember]);
		$property->setValue(NULL, $cMember);

	}

	private static function getMemberCache(): \ReflectionProperty {
		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');
	}

}
?>
