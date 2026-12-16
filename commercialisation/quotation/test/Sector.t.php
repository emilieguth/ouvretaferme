<?php
namespace quotation;

require_once __DIR__.'/QuotationBaseFixture.php';

/**
 * Les lignes qui citent une filière pointent-elles encore une filière qui existe ?
 *
 * `Quotation.sector`, `Follow.sector` et `CommunitySectorExclusion.sector` sont des entiers que
 * MySQL ne contrôle pas, et l'ORM ne pose aucune clé étrangère. Ces contrôles lisent la base telle
 * qu'elle est. Seules les six filières de Ouvretaferme se posent, dans la transaction et quand la
 * base ne les porte pas (`QuotationBaseFixture`) : la copie publique n'emporte pas le référentiel
 * des relevés de prix.
 *
 * Lancement : dev/test package=quotation file=Sector
 */
class SectorTest extends \dev\TransactionTest {

	use QuotationBaseFixture;

	protected function getTransactionModel(): \ModuleModel {
		return Sector::model();
	}

	public function setUp(): void {

		parent::setUp();

		$this->seedSectorsBase();

	}

	/**
	 * Aucune cotation sans filière, et aucune filière étrangère à son groupe.
	 *
	 * La colonne n'est plus un enum que MySQL contrôle mais un entier qui accepte n'importe quel
	 * nombre : c'est le seul contrôle qui reste en base sur ce que `Quotation.sector` désigne.
	 */
	public function testNoRowPointsToAMissingSector(): void {

		// L'ORM ne pose aucune clé étrangère et le lot supprime réellement une filière de
		// groupe : c'est le seul endroit du produit qui puisse laisser une référence
		// pendante. Les trois tables qui citent une filière sont contrôlées ensemble.
		$sectors = Sector::model()->select(['id'])->getCollection()->getIds();

		$pending = [];

		foreach(['quotation\\Follow' => 'suivi de ferme', 'quotation\\CommunitySectorExclusion' => 'filière masquée par un groupe', 'quotation\\Quotation' => 'cotation'] as $module => $libelle) {

			$count = $module::model()
				->whereSector('NOT IN', $sectors)
				->count();

			if($count > 0) {
				$pending[] = $count.' '.$libelle.'(s) pointent une filière supprimée';
			}

		}

		$this->assertEquals([], $pending, "aucune ligne ne pointe une filière qui n'existe plus");

	}

	public function testEveryQuotationPointsToAReachableSector(): void {

		$cQuotation = Quotation::model()
			->select(['id', 'name', 'community', 'sector' => ['community']])
			->whereStatus(Quotation::ACTIVE)
			->getCollection();

		$orphans = [];

		foreach($cQuotation as $eQuotation) {

			if($eQuotation['sector']->empty()) {
				$orphans[] = $eQuotation['name'].' (#'.$eQuotation['id'].') sans filière';
				continue;
			}

			if($eQuotation['sector']['community']->empty()) {
				continue;
			}

			if(
				$eQuotation['community']->empty() or
				$eQuotation['sector']['community']->is($eQuotation['community']) === FALSE
			) {
				$orphans[] = $eQuotation['name'].' (#'.$eQuotation['id'].') rangée dans la filière d\'un autre groupe';
			}

		}

		$this->assertEquals([], $orphans, "chaque cotation active pointe une filière qui lui est accessible");

	}

}
?>
