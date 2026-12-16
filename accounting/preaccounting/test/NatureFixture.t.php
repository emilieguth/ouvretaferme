<?php
namespace preaccounting;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le décor commun des propositions par nature : le dictionnaire et ce qu'une structure a retenu, écrits en
 * base commune, et les factures reçues, posées en mémoire ou écrites dans la base du décor comme la
 * synchronisation les écrit.
 *
 * Le dictionnaire s'écrit dans la transaction de la méthode, que `AccountingTest` ouvre sur la même
 * connexion : tout est défait au `tearDown()`. Chaque cas prend un SIREN tiré au hasard, pour ne croiser
 * aucun article de la dev.
 */
abstract class NatureFixtureTest extends \account\AccountingTest {

	use \structure\StructureConnectionFixture;

	/** Les fournisseurs des réponses de décor, qu'un test sur la lecture de l'installation remplace par les siens. */
	const SUPPLIERS = ['premier', 'second'];

	const PLAN = \financialYear\FinancialYear::AGRICULTURAL;

	/** Les comptes du plan agricole que les natures du test donnent, tous ouverts sauf mention. */
	const OPENED = ['626' => TRUE, '6064' => TRUE, '6063' => TRUE, '2184' => TRUE, '607' => TRUE, '60228' => TRUE, '60225' => TRUE];

	private int $lineId = 0;

	/** Les vendeurs écrits par le cas, par SIREN : la transaction les défait avec lui */
	private array $thirdParties = [];

	public function setUp(): void {

		parent::setUp();

		// La forme juridique décide des comptes d'un achat personnel, et l'apprentissage la lit sur la
		// structure connectée : le décor se tient à une forme inconnue, les cas qui la font varier la passent
		// à `getProposals()`
		$this->eStructure['legalCategory'] = NULL;

		$this->thirdParties = [];

		// Aucune nature des modèles par défaut : un cas qui en a besoin pose la sienne (`arbitrate()`), sans
		// dépendre du classement que l'installation déclare
		$this->arbitrate([]);

	}

	public function tearDown(): void {

		self::getReaderProperty()->setValue(NULL, NULL);

		parent::tearDown();

	}

	/**
	 * Ce que les réponses des modèles proposent pour chaque article du cas, par id d'article, sans lire ses
	 * colonnes : le cas écrit la sortie de `\company\ReaderLib::arbitrate()` qu'il lui faut. Un article absent
	 * n'a aucune nature des modèles.
	 *
	 * @param array<int, array{nature: ?string, natures: string[]}> $arbitrated
	 */
	protected function arbitrate(array $arbitrated): void {

		self::getReaderProperty()->setValue(NULL, [
			'suppliers' => fn() => static::SUPPLIERS,
			'classify' => fn() => throw new \Exception('The classification of the decor is never called'),
			'arbitrate' => fn(\company\DictionaryItem $eDictionaryItem) => $arbitrated[$eDictionaryItem['id']] ?? ['nature' => NULL, 'natures' => []],
			'disagrees' => fn() => throw new \Exception('The classification of the decor is never called'),
			'arbitrateSql' => fn() => 'NULL',
		]);

	}

	protected static function getReaderProperty(): \ReflectionProperty {
		return new \ReflectionProperty(\company\ReaderLib::class, 'reader');
	}

	/** Les réponses de décor des fournisseurs de `SUPPLIERS`, NULL quand aucun n'a répondu. */
	protected static function getRanking(?string $first, ?string $second): ?array {

		$ranking = [];

		foreach(array_combine(static::SUPPLIERS, [$first, $second]) as $supplier => $nature) {

			if($nature !== NULL) {
				$ranking[] = ['supplier' => $supplier, 'nature' => $nature, 'confidence' => \company\DictionaryItem::HIGH];
			}

		}

		return ($ranking === []) ? NULL : $ranking;

	}

	protected function getSiren(): string {

		return '9'.str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

	}

	protected function createItem(string $siren, string $name, ?string $first, ?string $second, ?string $shared = NULL, ?string $removed = NULL, string $status = \company\DictionaryItem::CLASSIFIED, ?string $decided = NULL): \company\DictionaryItem {

		$eDictionaryItem = new \company\DictionaryItem([
			'siren' => $siren,
			'direction' => \company\DictionaryItem::IN,
			'itemKey' => \company\DictionaryItemLib::getItemKey($name),
			'itemName' => $name,
			'sellerName' => 'Vendeur du décor',
			'status' => $status,
			'ranking' => self::getRanking($first, $second),
			'natureShared' => $shared,
			'natureDecided' => $decided,
			'natureRemoved' => $removed,
		]);

		// Sans build() : les natures viennent des modèles et de l'équipe, que le test pose telles quelles
		\company\DictionaryItemLib::createIgnore($eDictionaryItem);

		return $eDictionaryItem;

	}

	protected function retain(\company\DictionaryItem $eDictionaryItem, \structure\Structure $eStructure, string $nature): void {

		// Sans build() ni geste : le geste n'écrit que pour la structure connectée, et le test pose aussi les
		// natures retenues d'autres structures, que la proposition lit sans les avoir vues naître. Chacune sous sa
		// structure, comme son geste l'écrirait : la ligne vit dans la base commune
		$this->asConnected($eStructure, fn() => \company\DictionaryItemStructureLib::save(new \company\DictionaryItemStructure([
			'item' => $eDictionaryItem,
			'structure' => $eStructure,
			'nature' => $nature,
		])));

	}

	/**
	 * Une facture reçue en mémoire, avec ce que l'écran en charge : le rôle, le vendeur et les lignes.
	 *
	 * @param $lines `[[libellé, montant HT], …]`
	 */
	protected function createInvoicing(string $siren, array $lines): \invoicing\Invoicing {

		$cLine = new \Collection();

		$eInvoicing = new \invoicing\Invoicing([
			'id' => 990000000 + random_int(0, 9999999),
			'direction' => \invoicing\Invoicing::IN,
			'type' => 380,
			'seller' => new \thirdParty\ThirdParty(['id' => 1, 'siren' => $siren]),
			'cLine' => $cLine,
		]);

		foreach($lines as [$name, $amount]) {

			$id = ++$this->lineId;

			$cLine[$id] = new \invoicing\Line([
				'id' => $id,
				'invoicing' => $eInvoicing,
				'subtype' => NULL,
				'name' => $name,
				'netPriceExcludingVat' => $amount,
				'number' => 1.0,
				'accountNumber' => NULL,
				'dictionaryNature' => NULL,
			]);

		}

		return $eInvoicing;

	}

	/**
	 * Une facture reçue aux lignes sans compte, écrite dans la base du décor comme la synchronisation
	 * l'écrit.
	 *
	 * @param $lines `[[libellé, montant HT], …]`
	 */
	protected function createInvoicingReceived(string $siren, array $lines): \invoicing\Invoicing {

		$amount = array_sum(array_column($lines, 1));

		// Le nom d'un tiers est unique dans sa structure : un vendeur par SIREN, que ses factures suivantes
		// reprennent
		if(array_key_exists($siren, $this->thirdParties) === FALSE) {

			$eThirdParty = new \thirdParty\ThirdParty([
				'name' => 'Vendeur du décor '.$siren,
				'siren' => $siren,
			]);

			// Sans build() : le SIREN tiré au hasard n'a pas de clé de contrôle valide, et le test le veut
			// unique plutôt que vrai
			\thirdParty\ThirdPartyLib::create($eThirdParty);

			$this->thirdParties[$siren] = $eThirdParty;

		}

		$eThirdParty = $this->thirdParties[$siren];

		$partnerId = 990000000 + random_int(0, 9999999);

		$eInvoicing = new \invoicing\Invoicing([
			'partnerId' => $partnerId,
			// L'identifiant d'un partenaire qui n'est pas connecté : la nature d'une ligne ne lit rien de la
			// plateforme, et le décor ne s'y connecte pas
			'partner' => random_int(900000000, 999999999),
			'direction' => \invoicing\Invoicing::IN,
			'profile' => \invoicing\Invoicing::FINAL,
			'number' => 'ACH-'.$partnerId,
			'type' => 380,
			'date' => \Clock::date(),
			'status' => \invoicing\Invoicing::SYNCHRONIZED,
			'seller' => $eThirdParty,
			'buyer' => new \thirdParty\ThirdParty(),
			'invoice' => new \selling\Invoice(),
			'priceExcludingVat' => $amount,
			'priceIncludingVat' => round($amount * 1.2, 2),
			'netPriceIncludingVat' => round($amount * 1.2, 2),
			'paymentAmount' => round($amount * 1.2, 2),
			'hasVat' => TRUE,
			'vat' => round($amount * 0.2, 2),
			'vatByRate' => [['vatRate' => 20.0, 'amount' => $amount, 'vat' => round($amount * 0.2, 2)]],
			'pdpStatus' => \invoicing\InvoicingSetting::STATUS_RECEIVED,
			'createdAt' => \Clock::datetime(),
		]);

		// Sans build() : une facture reçue est posée par la synchronisation, pas par un formulaire
		\invoicing\InvoicingLib::create($eInvoicing);

		foreach($lines as $position => [$name, $amountLine]) {

			// Sans build() : la ligne est celle que la synchronisation écrit, sans compte
			\invoicing\LineLib::createIgnore(new \invoicing\Line([
				'invoicing' => $eInvoicing,
				'identifier' => (string)($position + 1),
				'name' => $name,
				'description' => '',
				'netPriceExcludingVat' => $amountLine,
				'netPriceIncludingVat' => round($amountLine * 1.2, 2),
				'vatRate' => 20.0,
				'accountNumber' => NULL,
			]));

		}

		// Ce que l'écran charge de la facture : son rôle, son vendeur et ses lignes
		return \invoicing\Invoicing::model()
			->select([
				'id', 'direction', 'type',
				'seller' => ['siren'],
				'cLine' => \invoicing\LineLib::delegateByInvoicing(),
			])
			->whereId($eInvoicing['id'])
			->get();

	}

	protected function getProposals(\invoicing\Invoicing $eInvoicing, array $opened = self::OPENED, ?int $legalCategory = NULL): array {

		$cInvoicing = new \Collection();
		$cInvoicing[$eInvoicing['id']] = $eInvoicing;

		return \company\NatureLib::getProposals(
			new \structure\Structure(['id' => $this->eStructure['id'], 'legalCategory' => $legalCategory]),
			self::PLAN,
			$cInvoicing,
			$opened
		);

	}

	/** Les rangs d'une facture reçue dans la liste que l'écran des achats affiche, sur le mois en cours. */
	protected function getMissingRows(\invoicing\Invoicing $eInvoicing): \Collection {

		$cItemMissing = ResumeLib::getMissingAccounts(
			$this->getStructureLoaded(), 'invoicing', date('Y-m-01', strtotime(\Clock::date())), date('Y-m-t', strtotime(\Clock::date())),
			\invoicing\Invoicing::IN,
			withSettled: TRUE
		);

		return $cItemMissing->find(fn($eLine) => $eLine['invoicing']->is($eInvoicing));

	}

	/** La structure avec ses exercices, comme une page de comptabilité la charge. */
	protected function getStructureLoaded(): \structure\Structure {

		$eStructure = \structure\StructureLib::getById($this->eStructure['id']);
		$eStructure['cFinancialYear'] = \financialYear\FinancialYearLib::getAll();
		$eStructure['eFinancialYear'] = \financialYear\FinancialYearLib::getByDate(\Clock::date());

		return $eStructure;

	}

	/** Le rang d'une facture d'une ligne, tel que l'écran le reçoit. */
	protected function getRow(string $siren, string $name, float $amount, array $opened = self::OPENED): \invoicing\Line {

		$eInvoicing = $this->createInvoicing($siren, [[$name, $amount]]);
		$eLine = $eInvoicing['cLine']->first();

		return $this->getRowOf($eLine, $eInvoicing, $this->getProposals($eInvoicing, $opened));

	}

	protected function getRowOf(\invoicing\Line $eLine, \invoicing\Invoicing $eInvoicing, array $proposals): \invoicing\Line {

		$cInvoicing = new \Collection();
		$cInvoicing[$eInvoicing['id']] = $eInvoicing;

		$cLineCouple = new \Collection();
		$cLineCouple[$eLine['id']] = $eLine;

		$eLine['proposal'] = $proposals[$eLine['id']];
		$eLine['isNature'] = TRUE;
		$eLine['cLineCouple'] = $cLineCouple;
		$eLine['cInvoicing'] = $cInvoicing;

		return $eLine;

	}

}
?>
