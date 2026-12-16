<?php
namespace shop;

/**
 * Qui télécharge le CSV des ventes d'une date : `Date::canDownloadCsv()`.
 *
 * Règle tranchée le 2026-09-14 (lot IMPEX) : le CSV est un export de données, permis à
 * l'administrateur de la structure qui télécharge, ou à celui de la structure de la boutique quand
 * elle est partagée. C'est la règle de `selling\Sale::canDownload()` pour le lot de ventes : sans la
 * seconde branche, l'administrateur d'une boutique partagée perdait le CSV d'une date dès qu'il
 * filtrait sur un producteur, alors que la sélection des mêmes ventes le lui rendait. Le PDF, document
 * de travail, reste sous `canDownload()` seul : un membre `selling` le garde.
 *
 * `canDownloadCsv()` ne répond qu'à la question du CSV, et s'appelle derrière `canDownload()` : la
 * route la pose sur la ligne suivante, et le menu n'est rendu que là où `canDownload()`, ou pour le
 * tableau des dates passées `Shop::canShare()`, l'a permis. Elle ne lit pas la boutique, que ce
 * tableau ne charge pas : elle pèse `Date.structure`, qui est la structure de la boutique (20 205
 * dates en dev, 0 écart, dont 882 de boutiques partagées), et la structure filtrée, qui n'est posée
 * que sur une boutique partagée.
 *
 * La route `date:downloadCsv` et le menu de `DateUi::getExportDropdown()` lisent cette méthode ; la
 * sentinelle `structure/ImportExportGuardSentinel` vérifie que la route l'appelle, ce test vérifie
 * ce qu'elle répond.
 *
 * Aucune écriture en base. Le membre connecté est injecté dans le cache de `MemberLib` par réflexion,
 * comme `structure/AccountingRights`, sur F1 (la boutique) et F3 (le producteur filtré), deux structures
 * du décor. La boutique porte un identifiant qui n'existe pas, et n'est lue que par
 * `canDownload()`, sur les cas qui disent aussi le PDF.
 *
 * Lancement : dev/test package=shop file=DateDownloadCsv
 */
class DateDownloadCsvTest extends \Test {

	const STRUCTURE_SHOP = \structure\FixtureLib::F1;
	const STRUCTURE_PRODUCER = \structure\FixtureLib::F3;

	protected \structure\Structure $eStructureShop;
	protected \structure\Structure $eStructureProducer;

	/** Un identifiant d'utilisateur par cas : le cache de MemberLib est indexé par utilisateur. */
	private int $userId = 900100;

	private \user\User $eUserInitial;
	private array $cMemberOnlineInitial;

	public function init(): void {

		$this->eStructureShop = \structure\StructureLib::getById(self::STRUCTURE_SHOP);
		$this->eStructureProducer = \structure\StructureLib::getById(self::STRUCTURE_PRODUCER);

		if($this->eStructureShop->empty() or $this->eStructureProducer->empty()) {
			throw new \Exception('Structures de référence #'.self::STRUCTURE_SHOP.' et #'.self::STRUCTURE_PRODUCER.' introuvables');
		}

		$this->eUserInitial = \user\ConnectionLib::getOnline();
		$this->cMemberOnlineInitial = self::getMemberCache()->getValue();

	}

	/** Les caches sont des propriétés de processus : la fin du test ne les annule pas d'elle-même. */
	public function finalize(): void {

		self::getMemberCache()->setValue(NULL, $this->cMemberOnlineInitial);
		\user\ConnectionLib::setOnline($this->eUserInitial);

	}

	public function testSharedShopAdminDownloadsProducerCsv(): void {

		$eDate = $this->createDate(shared: TRUE);
		$this->connectAs([self::STRUCTURE_SHOP => TRUE]);

		$this->assertTrue($eDate->canDownload($this->eStructureProducer), 'boutique partagée, filtre producteur : le PDF est permis');
		$this->assertTrue($eDate->canDownloadCsv($this->eStructureProducer), 'boutique partagée, filtre producteur : l\'administrateur de la boutique garde le CSV');
		$this->assertFalse($this->eStructureProducer->canManage(), 'le cas n\'éprouve la seconde branche que si le producteur n\'est pas administré');

	}

	public function testSharedShopAdminDownloadsWholeDateCsv(): void {

		$eDate = $this->createDate(shared: TRUE);
		$this->connectAs([self::STRUCTURE_SHOP => TRUE]);

		$this->assertTrue($eDate->canDownloadCsv(new \structure\Structure()), 'boutique partagée, toute la date : CSV permis à son administrateur');

	}

	public function testSellingMemberKeepsPdfButNotCsv(): void {

		$eDate = $this->createDate(shared: FALSE);
		$this->connectAs([self::STRUCTURE_SHOP => FALSE]);

		$this->assertTrue($eDate->canDownload(new \structure\Structure()), 'membre selling : le PDF reste permis');
		$this->assertFalse($eDate->canDownloadCsv(new \structure\Structure()), 'membre selling non administrateur : pas de CSV');

	}

	public function testPersonalShopAdminDownloadsCsv(): void {

		$eDate = $this->createDate(shared: FALSE);
		$this->connectAs([self::STRUCTURE_SHOP => TRUE]);

		$this->assertTrue($eDate->canDownloadCsv(new \structure\Structure()), 'boutique personnelle : CSV permis à l\'administrateur');

	}

	/**
	 * La règle du CSV admet l'administrateur du producteur sur ses ventes. Ce cas vérifie la réponse de
	 * `canDownloadCsv()` ; le téléchargement par la route `date:downloadCsv` est éprouvé par
	 * `shop/DateExport`.
	 */
	public function testCsvRuleAdmitsProducerAdminOnOwnSales(): void {

		$eDate = $this->createDate(shared: TRUE);
		$this->connectAs([self::STRUCTURE_PRODUCER => TRUE]);

		$this->assertTrue($eDate->canDownloadCsv($this->eStructureProducer), 'boutique partagée : canDownloadCsv() admet l\'administrateur du producteur sur ses ventes');
		$this->assertFalse($eDate->canDownloadCsv(new \structure\Structure()), 'boutique partagée : l\'administrateur du producteur n\'a pas le CSV de toute la date');

	}

	public function testSellingMemberOfSharedShopHasNoCsv(): void {

		$eDate = $this->createDate(shared: TRUE);
		$this->connectAs([self::STRUCTURE_SHOP => FALSE, self::STRUCTURE_PRODUCER => FALSE]);

		$this->assertFalse($eDate->canDownloadCsv($this->eStructureProducer), 'membre selling de la boutique et du producteur, sans administration : pas de CSV');
		$this->assertFalse($eDate->canDownloadCsv(new \structure\Structure()), 'membre selling de la boutique : pas de CSV de toute la date');

	}

	private function createDate(bool $shared): Date {

		return new Date([
			'id' => 999999999,
			'structure' => $this->eStructureShop,
			'shop' => new Shop([
				'id' => 999999999,
				'structure' => $this->eStructureShop,
				'shared' => $shared,
				'status' => Shop::OPEN,
			]),
		]);

	}

	/**
	 * Connecte un utilisateur fictif, membre des structures données, administrateur ou seulement
	 * vendeur selon la valeur.
	 *
	 * @param array<int, bool> $memberships structure => administrateur
	 */
	private function connectAs(array $memberships): void {

		$eUser = new \user\User(['id' => $this->userId++]);
		\user\ConnectionLib::setOnline($eUser);

		$cMember = new \Collection();

		foreach($memberships as $structure => $admin) {
			$cMember[$structure] = new \structure\Member([
				'structure' => $structure,
				'role' => new \structure\Role([
					'admin' => $admin,
					'selling' => TRUE,
				]),
			]);
		}

		$property = self::getMemberCache();
		$property->setValue(NULL, $property->getValue() + [$eUser['id'] => $cMember]);

	}

	private static function getMemberCache(): \ReflectionProperty {

		return new \ReflectionProperty(\structure\MemberLib::class, 'cMemberOnline');

	}

}
?>
