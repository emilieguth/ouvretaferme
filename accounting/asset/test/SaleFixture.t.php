<?php
namespace asset;

/**
 * Le décor des tests de l'écriture de vente (`SaleWriteTest`, `SaleRollBackTest`) : une fiche
 * vendue 2 000 € HT au 30/06/2026 sur F1, à l'engagement, assujettie et sur les débits, et la
 * lecture de la pièce par son hash.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class SaleFixtureTest extends AssetFixtureTest {

	protected const ENDED_DATE = '2026-06-30';
	protected const AMOUNT = 2000.0;
	protected const VAT_RATE = 20.0;

	private ?string $vatChargeabilityDecor = NULL;

	/**
	 * La pièce se lit au 44571, celui d'une TVA exigible sur les débits : F1 est sur les encaissements,
	 * et le cas qui les éprouve les repose (`setVatChargeability()`).
	 */
	public function setUp(): void {

		parent::setUp();

		// Les écritures portent leur auteur, l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline($this->getUser());

		$this->vatChargeabilityDecor = \structure\Structure::getConnected()->conf()['vatChargeability'];
		$this->setVatChargeability(\structure\Configuration::DEBIT);

	}

	/** La transaction défait la base, pas la configuration que la structure connectée a mémoïsée. */
	public function tearDown(): void {

		\structure\Structure::getConnected()->conf()['vatChargeability'] = $this->vatChargeabilityDecor;

		parent::tearDown();

	}

	/**
	 * L'exigibilité de la TVA de la structure (`structureConfiguration.vatChargeability`), écrite en base
	 * et relue par la structure connectée, qui la mémoïse (`Structure::conf()`).
	 */
	protected function setVatChargeability(string $vatChargeability): void {

		// Sans build() : le décor pose l'exigibilité que le cas éprouve, sans passer par l'écran des réglages.
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['vatChargeability' => $vatChargeability]);

		\structure\Structure::getConnected()->conf()['vatChargeability'] = $vatChargeability;

	}

	protected function eFinancialYear(): \financialYear\FinancialYear {

		return \financialYear\FinancialYearLib::getOpenFinancialYearByDate(self::ENDED_DATE);

	}

	/**
	 * Le régime ne change pas en cours d'exercice dans le produit : c'est le décor qui le pose, pour
	 * chaque cas parcouru. FinancialYearLib mémoïse les exercices, d'où la purge.
	 */
	protected function setRegime(\financialYear\FinancialYear $eFinancialYear, string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()->update($eFinancialYear, [
			'accountingMode' => $accountingMode,
			'accountingType' => ($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) ? \financialYear\FinancialYear::CASH : \financialYear\FinancialYear::ACCRUAL,
		]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		// La page connecte l'exercice qu'elle affiche, et `Asset::properties()` lit sa tenue sur lui.
		\structure\Structure::getConnected()['eFinancialYear'] = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($eFinancialYear['startDate']);

		\structure\ConfigurationHistory::model()
			->whereStructure($this->eStructure)
			->whereField('hasVat')
			->delete();
		\structure\ConfigurationHistoryLib::createForPeriod($this->eStructure, 'hasVat', $hasVat, $eFinancialYear['startDate']);

	}

	/**
	 * La structure entière, que la déclaration de TVA et le taux de vente lisent, quand la connectée n'en porte qu'une partie.
	 * Avec l'exercice consulté, que la page pose toujours (CompanyLib::load()) et dont le panneau de cession lit la tenue.
	 */
	protected function getStructure(): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId(static::STRUCTURE)
			->get();

		$eStructure['eFinancialYear'] = $this->eFinancialYear();

		return $eStructure;

	}

	protected function requireDecor(): bool {

		$eFinancialYear = $this->eFinancialYear();

		return (
			$this->assertDecorPresent($this->getUser()->notEmpty(), 'un membre de la structure '.static::STRUCTURE) and
			$this->assertDecorPresent($eFinancialYear->notEmpty(), 'un exercice ouvert au '.self::ENDED_DATE.' sur la structure '.static::STRUCTURE) and
			$this->assertDecorPresent($eFinancialYear->isAccrualEnabled(), 'un exercice à l\'engagement, porte ouverte, sur la structure '.static::STRUCTURE) and
			$this->assertDecorPresent(\structure\ConfigurationLib::getHasVatByDate($this->eStructure, self::ENDED_DATE), 'la structure '.static::STRUCTURE.' assujettie au '.self::ENDED_DATE)
		);

	}

	protected function createAsset(?bool $acquisitionVat = TRUE, array $input = []): Asset {

		$eAsset = self::asset($this->eFinancialYear(), $input + ['description' => 'Tracteur vendu']);

		// Saisie à part : le formulaire de création ne connaît pas la réponse « je ne sais pas » comme
		// défaut, et le test veut chacune des trois réponses.
		$eAsset['acquisitionVat'] = $acquisitionVat;
		AssetLib::update($eAsset, ['acquisitionVat']);

		return AssetLib::getById($eAsset['id']);

	}

	protected function eThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty(['name' => 'Acquéreur '.uniqid()]);

		// Sans build() : il ne vérifierait que le nom, que le test pose lui-même.
		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	protected function input(array $values = []): array {

		return $values + [
			'disposalReason' => Asset::SALE,
			'endedDate' => self::ENDED_DATE,
			'amountSold' => (string)self::AMOUNT,
			'vatRate' => (string)self::VAT_RATE,
		];

	}

	/**
	 * La page `asset/:dispose` exécutée pour de vrai (`\Page::execute`), avec la requête du lien de la
	 * fiche, puis le panneau rendu comme la vue choisie par la page le rend. Le rendu se fait dans la requête :
	 * le describer du compte des titres lit la structure dans GET(). `$request` complète la requête, par exemple
	 * de l'exercice consulté. Rend les données de la vue, le panneau et la vue désignée par la page :
	 * NULL pour `dispose`, `:disposeClosed` quand aucun exercice ne reçoit la sortie.
	 */
	protected function runDisposePage(Asset $eAsset, array $request = []): array {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit REQUEST('id')
		$request = ['id' => (string)$eAsset['id'], 'structure' => (string)static::STRUCTURE] + $request;

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute([['asset/index', 'dispose', [], NULL]], new \stdClass());
		} catch(\ViewAction $action) {
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$view = new \ReflectionProperty(\ViewAction::class, 'path')->getValue($action);
			$panel = match($view) {
				NULL => new RegisterUi()->dispose($data->eStructure, $data->eAsset, $data->isSaleOnDisposal, $data->endedDateDefault, $data->cOperationSold, $data->cAssetOtherPending, $data->vatRateDefault, $data->dateSoldMin, $data->endedDateRange, $data->isVatRateAsked),
				':disposeClosed' => new RegisterUi()->disposeClosed($data->eStructure, $data->eAsset),
			};
			return [$data, $panel, $view];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
		}

		throw new \Exception('asset/index:dispose n\'a pas rendu sa vue');

	}

	/** Les écritures du groupe de la vente, lues par le hash du 757 rattaché à la fiche. */
	protected function getSaleOperations(Asset $eAsset): \Collection {

		$cOperationProduct = AssetLib::getDisposalProducts($eAsset);

		if($cOperationProduct->empty()) {
			return new \Collection();
		}

		return \journal\Operation::model()
			->select(['id', 'accountLabel', 'type', 'amount', 'date', 'hash', 'vatRate', 'vatAccountNumber', 'vatRule', 'operation', 'thirdParty', 'journalCode' => ['code']])
			->whereHash($cOperationProduct->first()['hash'])
			->sort(['id' => SORT_ASC])
			->getCollection();

	}

	/** Le retrait est le geste d'un exploitant individuel, que la catégorie juridique de l'exercice dit. */
	protected function setIndividual(\financialYear\FinancialYear $eFinancialYear): void {

		// Sans build() : la catégorie juridique se change à l'ouverture de l'exercice, que le décor ne rejoue pas.
		\financialYear\FinancialYear::model()->update($eFinancialYear, ['legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL]);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/**
	 * Les motifs que la page `dispose` descend au panneau, lus comme elle sur l'exercice du décor, et cet
	 * exercice, ouvert, dont le panneau prend ses bornes. À reposer quand le cas change le régime de l'exercice.
	 */
	protected function setDisposalReasons(Asset $eAsset): void {

		$eAsset['eFinancialYearDisposal'] = $this->eFinancialYear();

		$disposalReasons = AssetLib::getDisposalReasons($this->eFinancialYear(), $eAsset);

		$eAsset['disposalReasons'] = $disposalReasons;
		$eAsset['disposalAmountReasons'] = AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => AssetLib::acceptDisposalAmount($disposalReason));
		$eAsset['disposalAmountRequiredReasons'] = AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => AssetLib::requireDisposalAmount($disposalReason));
		$eAsset['disposalThirdPartyReasons'] = AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => AssetLib::acceptDisposalThirdParty($disposalReason));
		$eAsset['disposalInKindReasons'] = AssetLib::filterDisposalReasons($disposalReasons, fn(string $disposalReason) => AssetLib::isDisposalInKind($disposalReason));
		$eAsset['eAccountTitles'] = new \account\Account();
		$eAsset['acceptDisposalTitles'] = AssetLib::acceptDisposalTitles($eAsset, $this->eFinancialYear());

	}

	protected function flatten(\Collection $cOperation): array {

		return array_values($cOperation->makeArray(fn($eOperation) => [
			// Les trois comptes de la pièce n'ont pas de zéro final : le compte nu se lit en retirant le bourrage.
			rtrim($eOperation['accountLabel'], '0'),
			$eOperation['type'],
			round((float)$eOperation['amount'], 2),
		]));

	}

	protected function findByClass(\Collection $cOperation, string $class): \journal\Operation {

		return $cOperation->find(fn($e) => \account\AccountLabelLib::isFromClass($e['accountLabel'], $class))->first() ?? new \journal\Operation();

	}

	/**
	 * Le nom du refus, pour qu'un cas ne passe pas au vert sur un autre refus que celui qu'il éprouve :
	 * le nom du fail pour un `FailAction`, la classe pour un `NotExpectedAction` (qui ne transmet pas
	 * son message à `\Exception`), NULL sans refus.
	 */
	protected function getRefusal(\Closure $write): ?string {

		try {
			$write();
		} catch(\FailAction $e) {
			$fail = new \ReflectionProperty(\FailAction::class, 'fail')->getValue($e);
			return is_string($fail) ? $fail : $fail->getLast();
		} catch(\NotExpectedAction) {
			return \NotExpectedAction::class;
		}

		return NULL;

	}

}
?>
