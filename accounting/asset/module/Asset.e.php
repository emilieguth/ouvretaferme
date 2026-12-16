<?php
namespace asset;

class Asset extends AssetElement {

	/**
	 * La reprise d'un bien par un associé, motif du panneau Céder d'une société : une vente à l'associé, que
	 * `build()` enregistre comme telle (`properties()`). Ce n'est pas une valeur de l'enum : l'associé est un
	 * acquéreur comme un autre, et rien ne distingue sa cession d'une vente, ni à l'écriture ni à la déclaration.
	 */
	const ASSOCIATE = 'associate';

	public function canRead(): bool {
		return \structure\Structure::getConnected()->canObserveAccounting();
	}

	public function canWrite(): bool {
		return \structure\Structure::getConnected()->canManageAccounting();
	}

	/**
	 * Un bien sorti de l'actif ne se modifie plus : sa sortie a passé ses écritures (valeur brute,
	 * valeur nette, prix) d'après la fiche telle qu'elle était, et toute modification les ferait
	 * diverger du journal. La règle porte la suppression (`acceptDelete()`), le champ rapide et l'API.
	 * Seul reste ouvert ce que la sortie fiscale demande, par `acceptUpdateFiscal()`.
	 */
	public function acceptUpdate(): bool {

		return ($this->isDisposed() === FALSE);

	}

	/**
	 * La fiche entière, valeur, dates et compte compris, ne se modifie plus dès qu'un exercice a été arrêté
	 * sur elle : sa dotation enregistrée, ou sa dépréciation arrêtée, dont le 68 et le 29 ont été calculés
	 * sur la fiche telle qu'elle était. Un terrain ou un titre n'a jamais de dotation, et c'est alors la
	 * seule dépréciation qui le fige.
	 */
	public function acceptUpdateAll(): bool {

		return (
			AssetLib::hasAmortization($this) === FALSE and
			($this->isInProgress() === FALSE or $this['status'] === Asset::WAITING) and
			DepreciationLib::isClosedForAsset($this) === FALSE
		);

	}

	/**
	 * Les dates d'entrée et le plan fiscal d'un bien sorti décident du court ou du long terme et des
	 * amortissements réputés de sa plus-value, et aucune écriture de la sortie ne les lit sur un bien
	 * sans dotation enregistrée. Une dotation enregistrée, elle, a été calculée sur eux : la fiche reste
	 * alors figée, comme `acceptUpdateAll()` la fige avant la sortie.
	 */
	public function acceptUpdateFiscal(): bool {

		return ($this->isDisposed() and AssetLib::hasAmortization($this) === FALSE);

	}

	public function assertUpdateFiscal(): bool {

		return $this->acceptUpdateFiscal() and $this->canUpdate();

	}

	public function acceptUpdateAcquisitionVat(): bool {

		return $this['status'] === Asset::ONGOING;

	}


	/**
	 * Une écriture rattachée en complément augmente la valeur brute : la fiche se fige pour elle comme pour sa
	 * modification entière (`acceptUpdateAll()`), dès une dotation enregistrée ou une dépréciation arrêtée.
	 * Un bien cédé ou mis au rebut se fige aussi : sa sortie a déjà compté son prix de revient. Au livre des
	 * recettes, qui n'enregistre aucune dotation, c'est la seule garde qui empêche de changer après coup la
	 * plus-value d'une cession.
	 */
	public function acceptAttach(): bool {

		return (
			$this->exists() and
			$this->isDisposed() === FALSE and
			$this['cAmortization']->empty() and
			DepreciationLib::isClosedForAsset($this) === FALSE
		);

	}

	/**
	 * Une fiche sans dotation part avec ses dépréciations tant qu'aucune n'est arrêtée
	 * (`AssetLib::delete()`). Une dépréciation arrêtée a son 29 au journal, et la fiche supprimée y
	 * laisserait un solde qui ne déprécie plus rien : `acceptUpdateAll()` la retient comme une dotation.
	 */
	public function acceptDelete(): bool {

		return $this->acceptUpdate() and $this->acceptUpdateAll();

	}

	/**
	 * Une fiche se défait avec l'import qui l'a créée, sortie comprise, puisque la purge efface l'import en
	 * entier (`CabinetImportLib::purge()`). La retiennent ce que `acceptUpdateAll()` refuse : une dotation
	 * enregistrée, une dépréciation arrêtée, ou une immobilisation en cours déjà soldée par une fiche.
	 */
	public function acceptPurge(): bool {

		return $this->acceptUpdateAll();

	}

	/**
	 * Une subvention se rattache tant qu'elle est en cours et qu'il lui reste à affecter : le contrôle
	 * de `Allocation::properties()` refuse une subvention qui n'est plus en cours, la route ne doit
	 * pas ouvrir un panneau qu'il refuserait.
	 */
	public function acceptAllocate(): bool {

		$this->expects(['isGrant', 'status', 'value']);

		return (
			$this['isGrant'] === TRUE and
			$this['status'] === Asset::ONGOING and
			AllocationLib::getRemainingAmount($this) > 0
		);

	}

	// Un dérogatoire s'ouvre dès que le plan fiscal peut dépasser l'économique : durée fiscale plus
	// courte, ou dégressif fiscal face à un linéaire économique dont les premières annuités sont
	// mécaniquement inférieures.
	public function isExcessProfile(): bool {

		$this->expects(['isGrant', 'economicMode', 'economicDuration', 'fiscalMode', 'fiscalDuration']);

		if($this['isGrant']) {

			return FALSE;

		}

		// Sans amortissement fiscal il n'y a rien à déroger, et fiscalDuration est alors NULL : la
		// comparaison le casterait vers 0 et rendrait TRUE pour n'importe quelle durée économique.
		if($this['fiscalMode'] === Asset::WITHOUT or $this['fiscalDuration'] === NULL) {

			return FALSE;

		}

		if($this['economicMode'] === Asset::LINEAR and $this['fiscalMode'] === Asset::DEGRESSIVE) {

			return TRUE;

		}

		return ($this['economicDuration'] > $this['fiscalDuration']);

	}

	/**
	 * Une valeur résiduelle ne s'amortit qu'en comptabilité : au réel, la base fiscale est le prix de revient
	 * entier, et l'écart se constate en amortissement dérogatoire (BOI-BIC-AMT-10-30-20 § 20 et § 30, applicable
	 * aux bénéfices agricoles par l'article 72 du CGI et BOI-BA-BASE-20-30-10-10 § 1).
	 */
	public function hasResidualDivergence(): bool {

		$this->expects(['isGrant', 'residualValue', 'economicMode', 'fiscalMode']);

		return (
			$this['isGrant'] === FALSE and
			(float)$this['residualValue'] > 0 and
			$this['economicMode'] !== Asset::WITHOUT and
			$this['fiscalMode'] !== Asset::WITHOUT
		);

	}

	/**
	 * Une durée fiscale plus longue que la durée comptable : l'amortissement comptable n'est déductible que dans la
	 * limite de l'amortissement fiscal (article 39 du CGI, 1, 2°). L'excédent de chaque année se réintègre hors
	 * comptabilité, puis se déduit sur la durée restante ou à la sortie (BOI-BIC-AMT-10-40-10 § 40). La déduction de
	 * l'année reste l'annuité fiscale quel que soit le mode de chaque plan (BOI-BIC-AMT-10-50-10 § 70 et § 80) : deux
	 * plans dégressifs peuvent donner une annuité fiscale plus forte, qui se dote au 145 et se reprend avant toute
	 * réintégration. Un linéaire économique face à un dégressif fiscal plus long est aussi un profil dérogatoire
	 * (isExcessProfile()).
	 */
	public function hasSlowerFiscalDivergence(): bool {

		$this->expects(['isGrant', 'economicMode', 'economicDuration', 'fiscalMode', 'fiscalDuration']);

		return (
			$this['isGrant'] === FALSE and
			$this['economicMode'] !== Asset::WITHOUT and
			$this['fiscalMode'] !== Asset::WITHOUT and
			$this['economicDuration'] !== NULL and
			$this['fiscalDuration'] !== NULL and
			$this['fiscalDuration'] > $this['economicDuration']
		);

	}

	/**
	 * La résiduelle est le seul écart entre les deux plans : ni profil divergent, ni dépréciation. Les dépréciations
	 * se lisent dans les révisions, comme le plan les lit (AmortizationLib::computeLinearTable()).
	 */
	public function isResidualOnlyDivergence(): bool {

		$this->expects(['cRevision']);

		return (
			$this->hasResidualDivergence() and
			$this->isExcessProfile() === FALSE and
			$this->hasDepreciation() === FALSE
		);

	}

	/**
	 * La durée fiscale plus longue est le seul écart entre les deux plans : ni profil dérogatoire, ni dépréciation.
	 * Une valeur résiduelle peut s'y ajouter, qui ne se constate pas davantage au micro (isResidualOnlyDivergence()).
	 */
	private function isSlowerFiscalOnlyDivergence(): bool {

		return (
			$this->hasSlowerFiscalDivergence() and
			$this->isExcessProfile() === FALSE and
			$this->hasDepreciation() === FALSE
		);

	}

	/**
	 * La fiche peut-elle doter le 145 ? Une durée fiscale plus longue face à un plan fiscal linéaire ne le dote jamais :
	 * le cumul fiscal reste sous celui d'un linéaire de la durée comptable, lui-même sous le cumul comptable, linéaire
	 * ou dégressif, et seule une annuité fiscale plus forte que la dotation se dote (article 39 B du CGI ;
	 * BOI-BIC-AMT-10-40-10 § 40). Deux plans dégressifs, une valeur résiduelle ou une dépréciation peuvent le doter.
	 */
	public function isExcessDotationPossible(): bool {

		$this->expects(['isExcess', 'fiscalMode']);

		if($this['isExcess'] === FALSE) {
			return FALSE;
		}

		return (
			$this->isSlowerFiscalOnlyDivergence() === FALSE or
			$this['fiscalMode'] !== Asset::LINEAR or
			$this->hasResidualDivergence()
		);

	}

	private function hasDepreciation(): bool {

		$this->expects(['cRevision']);

		return $this['cRevision']->find(fn($e) => $e['type'] === Revision::DEPRECIATION, limit: 1, default: new Revision())->notEmpty();

	}

	/**
	 * Le dérogatoire se constate-t-il sur cet exercice ? C'est une provision réglementée (PCG, art. 214-8), qui porte
	 * l'écart entre l'amortissement déduit au fiscal et le comptable. Au micro, l'abattement est réputé couvrir le
	 * linéaire (article 64 bis du CGI ; BOI-BA-BASE-15-20 § 50) : aucun amortissement ne s'y déduit, donc aucun écart
	 * ne s'y dote, quelle qu'en soit la cause, et rien ne s'y réintègre. Le 145 doté avant s'y reprend selon
	 * isExcessRecoveryIn().
	 */
	public function isExcessIn(\financialYear\FinancialYear $eFinancialYear): bool {

		$this->expects(['isExcess']);

		return ($this['isExcess'] and $eFinancialYear->isMicro() === FALSE);

	}

	/**
	 * Le 145 déjà doté se reprend-il sur cet exercice ? Au réel, dès que le dérogatoire s'y constate (isExcessIn()).
	 * Au micro, la clôture ne dote plus rien (PCG art. 214-8 ; article 64 bis du CGI, I, al. 5), mais aucun texte ne
	 * fixe le sort du stock doté avant le passage au micro (cadre de droit arrêté le 2026-12-05) : la reprise suit le
	 * plan, une lecture déduite de PCG art. 1222-78, qui reprend les amortissements dérogatoires selon la durée de vie
	 * du bien. L'écart né de la seule résiduelle ou d'une durée fiscale plus longue n'y a rien à reprendre : son stock
	 * reste en l'état jusqu'à la sortie, qui le solde (`AmortizationLib::recoverExcess()`).
	 */
	public function isExcessRecoveryIn(\financialYear\FinancialYear $eFinancialYear): bool {

		$this->expects(['isExcess']);

		if($this->isExcessIn($eFinancialYear)) {
			return TRUE;
		}

		return (
			$this['isExcess'] and
			$this->isResidualOnlyDivergence() === FALSE and
			$this->isSlowerFiscalOnlyDivergence() === FALSE
		);

	}

	// La reprise porte ce qui a été amorti avant elle. Un plan linéaire ne court qu'à partir de la
	// mise en service, le dégressif dès le mois d'acquisition : seul le premier peut n'avoir rien amorti
	// d'un bien acquis avant la reprise.
	public function isResumeObsolete(string $resumeDate): bool {

		$this->expects(['acquisitionDate', 'startDate', 'economicMode', 'fiscalMode']);

		if($this['acquisitionDate'] !== NULL and $this['acquisitionDate'] > $resumeDate) {
			return TRUE;
		}

		return (
			$this['startDate'] !== NULL and
			$this['startDate'] >= $resumeDate and
			in_array($this['economicMode'], [Asset::LINEAR, Asset::WITHOUT]) and
			in_array($this['fiscalMode'], [Asset::LINEAR, Asset::WITHOUT])
		);

	}

	/**
	 * Si la fiche déclare les amortissements de ses années hors micro d'avant Ouvretaferme, au réel ou au
	 * forfait (`fiscalAmortizationBefore`) : un bien qui s'amortit, mis en service avant le premier exercice,
	 * celui-ci réputé, et qui n'est pas repris, sa reprise couvrant déjà ces années (FixedAssetLib::getReputed()).
	 * La part conservée d'une cession partielle porte une reprise et garde le cumul de son bien d'origine
	 * (\taxReturn\FixedAssetLib::isReputedBefore()) : elle le montre et le corrige comme lui.
	 */
	public function acceptFiscalAmortizationBefore(\financialYear\FinancialYear $eFinancialYearFirst): bool {

		$this->expects(['accountLabel', 'resumeDate', 'fiscalAmortizationBefore', 'acquisitionDate', 'startDate']);

		$startDate = $this['startDate'] ?? $this['acquisitionDate'];

		return (
			AmortizationLib::isAmortizableAccount($this['accountLabel']) and
			($this['resumeDate'] === NULL or $this['fiscalAmortizationBefore'] !== NULL) and
			$startDate !== NULL and
			self::isFiscalAmortizationBeforeDeclarable($eFinancialYearFirst) and
			$startDate < $eFinancialYearFirst['startDate']
		);

	}

	/** Si une fiche de la structure peut déclarer un cumul d'avant le réputé : son premier exercice est réputé. */
	public static function isFiscalAmortizationBeforeDeclarable(\financialYear\FinancialYear $eFinancialYearFirst): bool {

		return (
			$eFinancialYearFirst->notEmpty() and
			($eFinancialYearFirst->isMicro() or $eFinancialYearFirst->isCashReceipts())
		);

	}

	/**
	 * Une immobilisation en cours ne sort jamais : soldée dans le bien fini, elle passe en ENDED, et
	 * c'est le bien fini qui se cède.
	 */
	public function acceptDispose(): bool {

		$this->expects(['status', 'isGrant', 'accountLabel']);

		return (
			$this['isGrant'] === FALSE
			and $this->isInProgress() === FALSE
			and in_array($this['status'], [Asset::ONGOING, Asset::ENDED])
			and \account\AccountLabelLib::isFromClasses($this['accountLabel'], \account\AccountSetting::FINANCIAL_ASSETS_NOT_DISPOSABLE_CLASSES) === FALSE
		);

	}

	/**
	 * Un bien corporel ou incorporel sans plan (terrain, fonds, mode sans amortissement) sort du
	 * bilan comme un autre, pour sa valeur entière au 657 (règlement ANC 2022-06) : le plan ne
	 * décide que de la dotation et du 28x.
	 */
	public function isOnBalanceSheet(): bool {

		$this->expects(['accountLabel', 'economicMode']);

		return (AmortizationLib::isAmortizable($this) or $this->isTangible() or $this->isIntangible() or $this->isFinancial());

	}

	public function hasSaleOperation(): bool {

		$this->expects(['accountLabel']);

		return ($this->isTangible() or $this->isIntangible() or $this->isFinancial());

	}

	/**
	 * Une immobilisation financière sort au 6671 et se vend au 7671, en résultat financier, et non au 657 et au
	 * 757 des immobilisations incorporelles et corporelles, en résultat d'exploitation.
	 */
	public function getDisposalNetValueClass(): string {

		$this->expects(['accountLabel']);

		return $this->isFinancial() ? \account\AccountSetting::CHARGE_FINANCIAL_ASSET_NET_VALUE_CLASS : \account\AccountSetting::CHARGE_ASSET_NET_VALUE_CLASS;

	}

	public function getDisposalProductClass(): string {

		$this->expects(['accountLabel']);

		return $this->isFinancial() ? \account\AccountSetting::PRODUCT_FINANCIAL_ASSET_VALUE_CLASS : \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS;

	}

	/**
	 * Une fiche sortie au motif « Sinistre ou vol » attend l'indemnité de l'assureur, qu'un 757 rattaché
	 * enregistre comme un prix de cession (BOI-BIC-PVMV-10-10-20 § 570). Un bien qui n'écrit pas de vente
	 * (`hasSaleOperation()`) n'en reçoit pas non plus.
	 */
	public function acceptIndemnity(): bool {

		$this->expects(['status', 'disposalReason', 'accountLabel']);

		return (
			$this['status'] === Asset::SCRAPPED and
			$this['disposalReason'] === Asset::LOSS and
			$this->hasSaleOperation()
		);

	}

	/**
	 * Le motif de sortie de la fiche peut-il porter un prix ? Une mise au rebut n'en accepte aucun (AssetLib::acceptDisposalAmount()).
	 * Une fiche sortie avant le champ du motif n'en a pas : son prix peut encore venir.
	 */
	public function acceptDisposalAmount(): bool {

		$this->expects(['disposalReason']);

		return ($this['disposalReason'] === NULL or AssetLib::acceptDisposalAmount($this['disposalReason']));

	}

	public function acceptSaleOnDisposal(?string $disposalReason): bool {

		if($disposalReason !== Asset::SALE) {
			return FALSE;
		}

		$this->expects(['accountLabel', 'cOperationSold', 'eFinancialYearSale', 'isSaleChargeableOnDelivery']);

		return (
			$this->hasSaleOperation() and
			$this['cOperationSold']->empty() and
			$this['eFinancialYearSale']->notEmpty() and
			($this['eFinancialYearSale']->isAccrualEnabled() or $this['isSaleChargeableOnDelivery'])
		);

	}

	public function isSoldWithoutProduct(): bool {

		$this->expects(['status', 'disposalReason']);

		return (
			$this['status'] === Asset::SOLD and
			$this->acceptSaleOnDisposal($this['disposalReason'])
		);

	}

	public function acceptSale(): bool {

		return (
			$this->isSoldWithoutProduct() and
			$this['eFinancialYearSale']->isClosed() === FALSE
		);

	}

	public function assertSale(): bool {

		return $this->acceptSale() and $this->canWrite();

	}

	/**
	 * Réviser un plan d'amortissement suppose qu'il en reste un à réviser.
	 *
	 * Le mode sans amortissement n'a pas de plan, une immobilisation en cours pas encore, une
	 * immobilisation sortie ou soldée n'en a plus : dans tous ces cas la révision poserait une base
	 * nulle et une durée résiduelle qui ne veut rien dire.
	 */
	public function acceptRevise(): bool {

		$this->expects(['status', 'economicMode', 'value', 'residualValue', 'cAmortization']);

		if($this['status'] !== Asset::ONGOING or $this->isInProgress()) {
			return FALSE;
		}

		if($this['economicMode'] === Asset::WITHOUT) {
			return FALSE;
		}

		return (round(AssetLib::getAmortizableBase($this, 'economic') - $this->sumAmortizations(), 2) > 0);

	}

	/**
	 * Déprécier suppose de la valeur au bilan à réduire, pas un plan à faire repartir.
	 *
	 * Une immobilisation SANS plan — terrain, fonds, droit au bail, ou fiche dont le mode est « sans
	 * amortissement » — est le cas d'école de la dépréciation, pas l'exception : c'est le seul
	 * instrument qui puisse abaisser sa valeur, puisqu'aucune dotation ne le fera jamais. Sa valeur
	 * nette est sa valeur brute, le plan ne lui en retire rien.
	 *
	 * Avec un plan, il faut qu'il reste de la valeur au bilan, valeur résiduelle comprise : un bien
	 * dont le plan est soldé garde sa résiduelle, et le test de dépréciation vaut pour tout actif
	 * (PCG art. 214-15). Son changement de durée reste fermé (`acceptRevise()`), il n'a plus de base
	 * à étaler (décidé le 2026-12-05).
	 *
	 * ⚠️ `isAmortizable()` répond « a-t-elle un plan », donc elle couvre les deux causes, le compte
	 * et le mode. Le plafond du montant reste porté par `Depreciation::amount.check`, qui le compare
	 * à la valeur nette : ici on n'ouvre que la porte.
	 */
	public function acceptDepreciate(): bool {

		$this->expects(['status', 'economicMode', 'value', 'residualValue', 'cAmortization']);

		if($this->isInProgress()) {
			return FALSE;
		}

		if($this->isAmortizable() === FALSE) {
			return ($this['status'] === Asset::ONGOING and (float)$this['value'] > 0);
		}

		// Un plan terminé (ENDED) laisse le bien au bilan pour sa valeur résiduelle
		return (
			in_array($this['status'], [Asset::ONGOING, Asset::ENDED], TRUE) and
			round((float)$this['value'] - $this->sumAmortizations(), 2) > 0
		);

	}

	/**
	 * Reprendre suppose qu'il reste quelque chose au compte 29 ET que le plan initial laisse de la
	 * place : le plafond se referme chaque année, une fiche dépréciée depuis longtemps peut n'avoir
	 * plus rien de reprenable par cette voie. Ce qui reste alors sort à la cession.
	 *
	 * Un bien sorti ne se reprend plus à la main : sa dépréciation est soldée par la sortie elle-même
	 * (PCG art. 1212-29), comme `acceptDepreciate()` lui refuse une dotation.
	 *
	 * La dépréciation d'un fonds commercial (207, 2071 compris) ne se reprend jamais (PCG art. 214-19) : seule
	 * sa sortie la solde (PCG art. 1212-29).
	 *
	 * Le montant reprenable est props-drillé par la page — une méthode d'élément ne calcule pas.
	 */
	public function acceptRecover(): bool {

		$this->expects(['status', 'accountLabel', 'recoverableAmount']);

		return (
			$this->isDisposed() === FALSE and
			$this->isGoodwill() === FALSE and
			$this['recoverableAmount'] > 0
		);

	}

	public function acceptAncillary(\financialYear\FinancialYear $eFinancialYear): bool {

		$this->expects(['isGrant', 'accountLabel', 'economicMode', 'startDate', 'endedDate']);

		return (
			$this['isGrant'] === FALSE and
			$this->isAmortizable() and
			$this['startDate'] <= $eFinancialYear['endDate'] and
			($this['endedDate'] === NULL or $this['endedDate'] >= $eFinancialYear['startDate'])
		);

	}

	public function isAmortizable(): bool {

		return $this->isInProgress() === FALSE and AmortizationLib::isAmortizable($this);

	}

	public function isTangible(): bool {

		return AssetLib::isTangibleAsset($this['accountLabel']);

	}

	/**
	 * Un bien reçoit des frais dans tous ses états, amorti ou sorti du bilan (F-07) : un vieux tracteur
	 * s'entretient. Une subvention ne coûte rien à l'usage, et une immobilisation en cours n'est pas encore
	 * un bien qu'on utilise.
	 */
	public function acceptExpense(): bool {

		$this->expects(['isGrant', 'accountLabel']);

		return ($this['isGrant'] === FALSE and $this->isInProgress() === FALSE);

	}

	/** Un bien sorti du bilan garde ses frais antérieurs, et n'en reçoit plus après le jour de sa sortie (FI-12). */
	public function acceptExpenseDate(string $date): bool {

		$this->expects(['endedDate']);

		return ($this['endedDate'] === NULL or $date <= $this['endedDate']);

	}

	public function isInProgress(): bool {

		return AssetLib::isInProgress($this['accountLabel']);

	}

	/**
	 * Cédé ou mis au rebut : le bien a quitté l'actif. `endedDate` ne suffit pas à le dire, elle date
	 * aussi la fin d'un plan (ENDED), où le bien reste au bilan.
	 */
	public function isDisposed(): bool {

		$this->expects(['status']);

		return in_array($this['status'], [Asset::SOLD, Asset::SCRAPPED], TRUE);

	}

	/** Le fonds commercial (207), fonds agricole résiduel (2071) compris. */
	public function isGoodwill(): bool {

		return \account\AccountLabelLib::isFromClass($this['accountLabel'], (string)\account\AccountSetting::ASSET_GOODWILL_CLASS);

	}

	public function isVehicle(): bool {

		return \account\AccountLabelLib::isFromClass($this['accountLabel'], \account\AccountSetting::TRANSPORT_ASSETS_CLASS);

	}

	public function isIntangible(): bool {

		return AssetLib::isIntangibleAsset($this['accountLabel']);

	}

	public function isFinancial(): bool {

		return AssetLib::isFinancialAsset($this['accountLabel']);

	}

	public function isTangibleLiving(): bool {

		return AssetLib::isTangibleLivingAsset($this['accountLabel']);

	}

	/**
	 * Montant non encore attaché à une écriture comptable.
	 *
	 * Seuls les liens qui portent la valeur brute s'en déduisent. Une dotation ou une écriture de
	 * sortie est rattachée à la fiche sans rien justifier de son prix d'acquisition : les compter
	 * rendait le reste à ventiler négatif dès le premier amortissement.
	 */
	public function amountLeftToAttach(): float {

		$attached = $this['cOperationAsset']
			->find(fn($e) => in_array($e['mode'], [\journal\OperationAsset::ADD, \journal\OperationAsset::MATCH]))
			->sum(fn($e) => $e['amount']);

		return round($this['value'] - ($attached ?? 0), 2);
	}

	/** Calcule la somme des amortissements *économiques* comptabilisés. */
	/**
	 * Le cumul repris ne compte qu'avec sa date de reprise : c'est elle qui borne le plan et sépare
	 * ce qui a été amorti avant l'entrée dans l'outil de ce que l'outil a lui-même doté. Sans elle,
	 * l'ajouter compte deux fois les mêmes amortissements et rend la valeur nette négative, alors que
	 * computeLinearTable() l'ignore dans ce cas : les deux lectures doivent dire la même chose.
	 */
	public function sumAmortizations(): float {

		$this->expects(['economicAmortization', 'resumeDate', 'cAmortization']);

		$resumed = $this['resumeDate'] !== NULL ? $this['economicAmortization'] : 0;

		// Le transfert d'une dépréciation au 28 (avis CNC 2006-12) est une dotation aux amortissements. Celui d'avant la
		// reprise, qu'une part conservée reçoit du bien entier, est déjà dans son cumul repris.
		return $resumed + $this['cAmortization']
			->find(fn($e) => (
				$e['type'] === Amortization::ECONOMIC or
				($e['type'] === Amortization::TRANSFER and ($this['resumeDate'] === NULL or $e['date'] >= $this['resumeDate']))
			))
			->sum('amount');

	}

	/**
	 * Les dotations aux dépréciations de la fiche moins leurs reprises annuelles. La reprise d'une sortie
	 * solde le 29x sans s'enregistrer en reprise (`AssetLib::dispose()`) : le solde d'une fiche sortie
	 * reste celui que la sortie a repris, et celui d'une fiche cédée en partie se lit sur sa projection
	 * (`AssetLib::getPartialDisposalProjection()`), qui n'en retient que la part cédée.
	 */
	public function getDepreciationBalance(): float {

		$this->expects(['cDepreciation', 'cAmortization']);

		// Le transfert au 28 et la reprise annuelle de la part non déductible soldent aussi le 29
		return round(
			$this['cDepreciation']->find(fn($e) => $e['way'] === Depreciation::DOTATION)->sum('amount')
			- $this['cDepreciation']->find(fn($e) => $e['way'] === Depreciation::RECOVERY)->sum('amount')
			- $this['cAmortization']->find(fn($e) => in_array($e['type'], [Amortization::TRANSFER, Amortization::RELEASE], TRUE))->sum('amount'),
			2
		);

	}

	public static function getSelection(): array {

		return parent::getSelection() + [
			'assetInProgress' => ['id', 'description', 'accountNumber', 'accountLabel', 'value'],
			'splitFrom' => ['id', 'description', 'accountLabel', 'value'],
			// Le lien inverse de splitFrom. new AssetModel() et non Asset::model() : le singleton est
			// celui de la requête appelante, le réutiliser ici l'effacerait.
			'eAssetKept' => new AssetModel()
				->select(['id', 'description', 'accountLabel', 'value'])
				->delegateElement('splitFrom'),
			'thirdParty' => ['id', 'name'],
			'account?' => fn($e) => \account\Account::delegate($e, 'accountNumber'),
			'cAmortization' => Amortization::model()
        ->select(Amortization::getSelection())
				->sort(['date' => SORT_ASC])
        ->delegateCollection('asset'), // Ne pas modifier l'index (qui correspond à année 1, année 2 etc.)
			'cDepreciation' => Depreciation::model()
        ->select(Depreciation::getSelection())
				->sort(['date' => SORT_ASC])
        ->delegateCollection('asset'),
			'cRevision' => Revision::model()
				->select(
					Revision::getSelection()
					// La dépréciation qui a produit la révision : l'historique affiche le montant perdu,
					// qui vit sur elle et non sur la révision. La charger ici évite de la rapprocher
					// après coup sur l'exercice, rapprochement qui n'était juste que tant qu'un exercice
					// ne porte qu'une dépréciation par fiche.
					+ ['depreciation' => Depreciation::getSelection()]
				)
				->sort(['date' => SORT_ASC])
				->delegateCollection('asset'),
			'cOperationAsset' => \journal\OperationAssetLib::delegateByAsset(),
			];

	}

	/**
	 * Le formulaire web laisse saisir une durée en mois ou en années et poste l'unité choisie ;
	 * les autres appelants (API, import CSV) la donnent toujours en mois, comme en base.
	 */
	private static function getDurationScale(array $input, string $property): string {

		$scale = $input[$property] ?? 'month';

		if(in_array($scale, ['month', 'year']) === FALSE) {
			throw new \NotExpectedAction('Unknown scale value');
		}

		return $scale;

	}

	/**
	 * Ce qu'une étape lit d'une propriété voisine : sa valeur construite à l'instant, ou, sur une fiche
	 * enregistrée dont la liste ne la construit pas, sa valeur en base. La modification de la sortie fiscale
	 * (`AssetLib::getPropertiesUpdateFiscal()`) ne poste ni le compte ni le mode économique et passe pourtant
	 * par les mêmes contrôles que la modification complète. Une propriété postée et refusée, ou absente d'une
	 * fiche neuve, n'a pas de valeur à lire : l'étape s'écarte.
	 */
	private function isKnown(string $property, \PropertyList $l): bool {

		return ($l->isBuilt($property) or ($l->hasProperty($property) === FALSE and $this->exists()));

	}

	public static function properties(\PropertyList $l): void {

		$l->property('accountLabel')
			/**
			 * Le livre des recettes n'écrit pas la fiche au journal : il n'y a pas de sous-compte à choisir, le
			 * champ n'est pas proposé (`RegisterUi`), et le numéro se déduit du compte. Un compte refusé a déjà
			 * son message, et le numéro n'a alors rien d'où se déduire.
			 */
			->addAfterCast('class', function(?string &$accountLabel, \PropertyList $l): bool {

				if(\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts()) {

					$l->skipIfNotBuilt('accountNumber');

					$accountLabel = \account\AccountLabelLib::pad($this['accountNumber']);

				}

				return \account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::ASSET_GENERAL_CLASS)
					or \account\AccountLabelLib::isFromClass($accountLabel, \account\AccountSetting::GRANT_ASSET_CLASS);

			})
			->addAfterCheck('consistency', function(?string &$accountLabel, \PropertyList $l): bool {

				if($l->isBuilt('accountNumber') === FALSE) {
					return TRUE;
				}

				return \account\AccountLabelLib::isFromClass($accountLabel, $this['accountNumber']);

			});

		$l->property('accountNumber')
			->addAfterCheck('asset', function(?string $accountNumber): bool {

				return $accountNumber !== NULL and (AssetLib::isAsset($accountNumber) or AssetLib::isGrant($accountNumber));

			})
			/**
			 * Le registre du livre des recettes tient les biens de l'exploitation. Une subvention d'équipement n'en
			 * est pas un, et au micro-BA elle est hors de l'assiette (CGI art. 64 bis, I ; BOI-BA-BASE-15-10 § 250).
			 */
			->addAfterCheck('grant', function(string $accountNumber): bool {

				return (
					\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() === FALSE or
					AssetLib::isGrant($accountNumber) === FALSE
				);

			})
			/**
			 * Le livre des recettes n'a pas d'immobilisation en cours, qu'aucune écriture n'y vire au compte du bien
			 * fini, et il ne passe ni amortissement ni dépréciation : les comptes 23 et 29 n'y désignent aucun bien.
			 */
			->addAfterCheck('cashReceipts', function(string $accountNumber): bool {

				return (
					\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts() === FALSE or
					\account\AccountLabelLib::isFromClasses($accountNumber, [\account\AccountSetting::IN_PROGRESS_ASSETS_CLASS, \account\AccountSetting::ASSET_DEPRECIATION_CLASS]) === FALSE
				);

			});

		$l->property('type')
			->addAfterCheck('consistency', function(?string $type, \PropertyList $l): bool {

				if($l->isBuilt('accountLabel') === FALSE) {
					return TRUE;
				}

				if(\account\AccountLabelLib::isFromClass($this['accountLabel'], \account\AccountSetting::GRANT_ASSET_CLASS)) {
					return $type === NULL or in_array($type, [Asset::WITHOUT]);
				}

				if(\account\AccountLabelLib::isFromClass($this['accountLabel'], \account\AccountSetting::ASSET_GENERAL_CLASS)) {
					return in_array($type, [Asset::LINEAR, Asset::WITHOUT, Asset::DEGRESSIVE]);
				}

				return FALSE;

			});

		$l->property('amortizableBase')
			->addAfterCheck('checkValue', function(?float $amortizableBase, \PropertyList $l): bool {

				if($l->isBuilt('value') === FALSE or $amortizableBase === NULL) {
					return TRUE;
				}

				return($this['value'] >= $amortizableBase);

			});

		$l->property('economicMode')
			->addAfterCast('forced', function(?string &$economicMode, \PropertyList $l): bool {

				$eStructure = \structure\Structure::getConnected();
				if($eStructure['eFinancialYear']->isCashReceipts()) {
					$economicMode = Asset::WITHOUT;
				}

				if($this->isKnown('accountLabel', $l) and AssetLib::isInProgress($this['accountLabel'])) {
					$economicMode = Asset::WITHOUT;
				}

				return TRUE;
			})
			->addAfterCheck('incompatible', function(?string &$economicMode, \PropertyList $l): bool {

				$eStructure = \structure\Structure::getConnected();
				if($eStructure['eFinancialYear']->isCashReceipts()) {
					$economicMode = Asset::WITHOUT;
					return TRUE;
				}

				if(
					$l->isBuilt('accountLabel') === FALSE or $economicMode === NULL or $economicMode === Asset::WITHOUT or
					AssetLib::isGrant($this['accountLabel'])
				) {
					return TRUE;
				}

				return AmortizationLib::isAmortizableAccount($this['accountLabel']);

			});

		$l->property('economicDuration')
			->addAfterCast('months', function(?int &$economicDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('economicMode') === FALSE or
					$this['economicMode'] === Asset::WITHOUT
				) {
					return TRUE;
				}

				$scale = self::getDurationScale($l->input, 'economicDurationScale');

				if($scale === 'year') {
					$economicDuration *= 12;
				}

				return TRUE;

			})
			->addAfterCheck('unexpected', function(?int $economicDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('economicMode') === FALSE or
					$this['economicMode'] === Asset::WITHOUT
				) {
					return TRUE;
				}

				return ((int)$economicDuration !== 0);

			})
			->addAfterCheck('missing', function(?int $economicDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('economicMode') === FALSE or
					$this['economicMode'] === Asset::WITHOUT
				) {
					return TRUE;
				}

				return ($economicDuration !== NULL);

			})
			/**
			 * La durée est en mois à ce stade, l'étape months ayant converti l'échelle, et tooLong comme
			 * degressive comparent donc des mois, ici comme sur fiscalDuration. La borne de tooLong
			 * est celle du barème embarqué, cinquante ans : au-delà c'est une faute de frappe,
			 * et le plan compte une ligne par exercice — 25 000 mois en produisent 2 084, qui
			 * s'affichent sur la fiche, le registre, le PDF et le CSV.
			 */
			->addAfterCheck('tooLong', function(?int $economicDuration): bool {

				if($economicDuration === NULL) {
					return TRUE;
				}

				return ($economicDuration <= AssetSetting::AMORTIZATION_DURATION_MAX);

			})
			->addAfterCheck('degressive', function(?int $economicDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('economicMode') === FALSE or
					$this['economicMode'] !== Asset::DEGRESSIVE
				) {
					return TRUE;
				}

				return ($economicDuration >= 36);

			});

		$l->property('fiscalMode')
			/**
			 * Au livre des recettes, la plus-value de cession se calcule comme au réel, sur des amortissements
			 * réputés pratiqués selon le mode linéaire (CGI art. 64 bis, I ; CGI art. 50-0, 1 ; CGI art. 102 ter, 1).
			 * Le mode ne se choisit donc pas : linéaire pour un bien qui se déprécie, sans pour un terrain ou un titre.
			 */
			->addAfterCast('forced', function(?string &$fiscalMode, \PropertyList $l): bool {

				$eStructure = \structure\Structure::getConnected();
				if($eStructure['eFinancialYear']->isCashReceipts()) {
					$fiscalMode = ($this->isKnown('accountLabel', $l) and AmortizationLib::isAmortizableAccount($this['accountLabel'])) ? Asset::LINEAR : Asset::WITHOUT;
				}

				if($this->isKnown('accountLabel', $l) and AssetLib::isInProgress($this['accountLabel'])) {
					$fiscalMode = Asset::WITHOUT;
				}

				return TRUE;

			})
			->addAfterCheck('incompatible', function(?string &$fiscalMode, \PropertyList $l): bool {

				if(
					$this->isKnown('accountLabel', $l) === FALSE or $fiscalMode === NULL or $fiscalMode === Asset::WITHOUT or
					AssetLib::isGrant($this['accountLabel'])
				) {
					return TRUE;
				}

				return AmortizationLib::isAmortizableAccount($this['accountLabel']);

			});

		$l->property('fiscalDuration')
			->addAfterCast('months', function(?int &$fiscalDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('fiscalMode') === FALSE or
					$this['fiscalMode'] === Asset::WITHOUT
				) {

					// Au livre, le mode suit le compte (`fiscalMode.forced`) : un bien qui ne se déprécie pas n'a pas de
					// durée, même postée par le champ qu'un autre compte avait ouvert
					if($l->isBuilt('fiscalMode') and \structure\Structure::getConnected()['eFinancialYear']->isCashReceipts()) {
						$fiscalDuration = NULL;
					}

					return TRUE;

				}

				$scale = self::getDurationScale($l->input, 'fiscalDurationScale');

				// NULL * 12 vaut 0 : une durée vidée se refuserait comme nulle et non comme absente (`missing`)
				if($scale === 'year' and $fiscalDuration !== NULL) {
					$fiscalDuration *= 12;
				}

				return TRUE;

			})
			->addAfterCheck('unexpected', function(?int &$fiscalDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('fiscalMode') === FALSE or
					$this['fiscalMode'] === Asset::WITHOUT
				) {
					return TRUE;
				}

				if($l->isBuilt('economicDuration') and $l->input['fiscalDuration'] === '') {
					$fiscalDuration = $this['economicDuration'];
				}

				// Une durée absente se refuse à l'étape suivante (`missing`), sous son propre message
				return ($fiscalDuration !== 0);

			})
			->addAfterCheck('missing', function(?int $fiscalDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('fiscalMode') === FALSE or
					$this['fiscalMode'] === Asset::WITHOUT
				) {
					return TRUE;
				}

				return ($fiscalDuration !== NULL);

			})
			->addAfterCheck('tooLong', function(?int $fiscalDuration): bool {

				if($fiscalDuration === NULL) {
					return TRUE;
				}

				return ($fiscalDuration <= AssetSetting::AMORTIZATION_DURATION_MAX);

			})
			->addAfterCheck('degressive', function(?int $fiscalDuration, \PropertyList $l): bool {

				if(
					$l->isBuilt('fiscalMode') === FALSE or
					$this['fiscalMode'] !== Asset::DEGRESSIVE
				) {
					return TRUE;
				}

				return ($fiscalDuration >= 36);

			});

		$l->property('startDate')
			->addAfterCheck('missing', function(?string $startDate, \PropertyList $l): bool {

				if($this->isKnown('economicMode', $l) === FALSE or $this['economicMode'] !== Asset::LINEAR) {
					return TRUE;
				}

				return $startDate !== NULL;

			})
			->addAfterCheck('inconsistency', function(?string &$startDate, \PropertyList $l): bool {

				if($l->isBuilt('acquisitionDate') === FALSE) {
					return TRUE;
				}

				// Les amortissements réputés du livre partent de la mise en service (BOI-BIC-AMT-20-10 § 120), que le
				// formulaire préremplit avec l'acquisition : une saisie qui n'en poste pas garde ce même défaut
				$eStructure = \structure\Structure::getConnected();
				if($eStructure['eFinancialYear']->isCashReceipts() and $startDate === NULL) {
					$startDate = $this['acquisitionDate'];
				}

				return $startDate >= $this['acquisitionDate'];

			})
			->addAfterCheck('future', function(?string $startDate, \PropertyList $l): bool {

				if($l->isBuilt('acquisitionDate') === FALSE) {
					return TRUE;
				}

				return $this['acquisitionDate'] <= \Clock::date();

			})
			// La clôture d'un exercice n'écrit les dotations que des fiches qui existent ce jour-là : un bien saisi
			// après elle, en service pendant cet exercice, sortirait sans l'annuité de cet exercice. La reprise la
			// compte dans le cumul repris (`AmortizationLib::resume()`). Le livre des recettes n'écrit aucune dotation
			// et ne propose pas la reprise (`RegisterUi`). Seule la création refuse : une fiche existante reste
			// modifiable telle qu'elle a été saisie.
			->addAfterCheck('closed', function(?string $startDate, \PropertyList $l): bool {

				if(
					$this->exists() or
					$startDate === NULL or
					// Le plan refait d'une ligne du tableau d'un cabinet part de l'origine, sans reprise
					// (`CabinetLib::recompute()`), et n'est jamais écrit
					$l->origin === 'recompute' or
					// La transformation d'une immobilisation en cours écrit son virement à la date d'acquisition, que
					// la création exige dans un exercice ouvert (`Asset::acquisitionDate.closed`) : la mise en service,
					// qui ne la précède pas, n'y tombe jamais dans un exercice clos, et le formulaire n'a pas de reprise
					($this->offsetExists('eAssetInProgress') and $this['eAssetInProgress']->notEmpty()) or
					$this->isKnown('economicMode', $l) === FALSE or
					$l->isBuilt('fiscalMode') === FALSE or
					($this['economicMode'] === Asset::WITHOUT and $this['fiscalMode'] === Asset::WITHOUT) or
					\structure\Structure::getConnected()['eFinancialYear']->isCashReceipts()
				) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getByDate($startDate);

				if($eFinancialYear->empty() or $eFinancialYear['status'] !== \financialYear\FinancialYear::CLOSE) {
					return TRUE;
				}

				// La date de reprise se construit après la mise en service (`AssetLib::getPropertiesCreate()`) : elle se
				// lit telle que postée, absente quand le corps ne la porte pas
				$resumeDate = $l->input['resumeDate'] ?? NULL;

				return ($resumeDate !== NULL and $resumeDate !== '');

			})
			// Le formulaire et l'API repostent toutes les dates : une fiche dont la reprise est déjà sans
			// objet doit rester modifiable, seul le passage à « sans objet » se refuse.
			->addAfterCheck('resumeObsolete', function(?string $startDate, \PropertyList $l): bool {

				if(
					$this->exists() === FALSE or
					$l->isBuilt('acquisitionDate') === FALSE or
					$this->isKnown('economicMode', $l) === FALSE or
					$l->isBuilt('fiscalMode') === FALSE
				) {
					return TRUE;
				}

				$eAssetBefore = AssetLib::getById($this['id'], ['resumeDate', 'acquisitionDate', 'startDate', 'economicMode', 'fiscalMode']);

				if($eAssetBefore['resumeDate'] === NULL) {
					return TRUE;
				}

				$eAssetAfter = new Asset([
					'acquisitionDate' => $this['acquisitionDate'],
					'startDate' => $startDate,
					'economicMode' => $this['economicMode'],
					'fiscalMode' => $this['fiscalMode'],
				]);

				if(
					$eAssetAfter->isResumeObsolete($eAssetBefore['resumeDate']) === FALSE or
					$eAssetBefore->isResumeObsolete($eAssetBefore['resumeDate'])
				) {
					return TRUE;
				}

				// Un `return FALSE` ne transmet au message que l'élément et la valeur postée : la date de reprise, lue en base, passe par l'exception
				throw new \FailException('asset\Asset::startDate.resumeObsolete', ['resumeDate' => $eAssetBefore['resumeDate']]);

			});

		$l->property('acquisitionDate')
			->addAfterCast('inProgress', function(?string &$acquisitionDate, \PropertyList $l): bool {

				if($this->isKnown('accountLabel', $l) === FALSE) {
					return TRUE;
				}

				if(AssetLib::isInProgress($this['accountLabel'])) {
					$acquisitionDate = NULL;
					return TRUE;
				}

				return $acquisitionDate !== NULL;

			})
			->addAfterCheck('future', function(?string $acquisitionDate, \PropertyList $l): bool {

				if($this->isKnown('accountLabel', $l) === FALSE or AssetLib::isInProgress($this['accountLabel'])) {
					return TRUE;
				}

				return \util\DateLib::isValid($acquisitionDate) and $acquisitionDate <= \Clock::date();

			});

		$l->property('acquisitionVat')
			->addAfterCast('notSubject', function(?bool &$acquisitionVat, \PropertyList $l): bool {

				// Sans assujettissement à la date d'achat, aucune TVA n'a pu être déduite : la réponse est
				// connue, quel que soit le régime, et l'écran qui ne pose pas la question n'envoie rien
				if(
					$this->isKnown('acquisitionDate', $l) and
					$this['acquisitionDate'] !== NULL and
					\structure\ConfigurationLib::getConfigurationForDate(\structure\Structure::getConnected(), 'hasVat', $this['acquisitionDate']) === FALSE
				) {
					$acquisitionVat = FALSE;
				}

				return TRUE;

			});

		$l->property('resumeDate')
			->addAfterCheck('inconsistent', function(?string $resumeDate, \PropertyList $l): bool {

				if($resumeDate === NULL) {
					return TRUE;
				}

				if($l->isBuilt('acquisitionDate') === FALSE) {
					return TRUE;
				}

				// isResumeObsolete() exige les quatre propriétés, qu'une liste partielle ou un refus laisse
				// absentes de l'élément.
				if($l->isBuilt('startDate') and $l->isBuilt('economicMode') and $l->isBuilt('fiscalMode')) {
					$isObsolete = $this->isResumeObsolete($resumeDate);
				} else {
					$isObsolete = ($this['acquisitionDate'] > $resumeDate);
				}

				return ($isObsolete === FALSE);

			})
			->addAfterCheck('notOpen', function(?string $resumeDate): bool {

				if($resumeDate === NULL) {
					return TRUE;
				}

				$cFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYears();
				foreach($cFinancialYear as $eFinancialYear) {
					if($resumeDate === $eFinancialYear['startDate']) {
						return TRUE;
					}
				}

				return FALSE;

			})
			// Un bien dont le plan s'achève avant le premier exercice de la structure est déjà
			// entièrement amorti à son entrée dans l'outil. Sans date de reprise, son cumul reste nul :
			// le registre le lit comme amorti — il somme les périodes théoriques antérieures — mais
			// sumAmortizations() le lit comme neuf, et une sortie passe sa valeur brute entière en
			// charge. Mesuré : 8 fiches du parc, 49 770 €, dont une déjà sortie pour 6 500 €.
			->addAfterCheck('required', function(?string $resumeDate, \PropertyList $l): bool {

				if($resumeDate !== NULL) {
					return TRUE;
				}

				if(
					$l->isBuilt('startDate') === FALSE
					or $l->isBuilt('economicDuration') === FALSE
					or $l->isBuilt('economicMode') === FALSE
				) {
					return TRUE;
				}

				$endDate = AssetLib::updateEndDate($this);

				if($endDate === NULL) {
					return TRUE;
				}

				$eFinancialYearFirst = \financialYear\FinancialYearLib::getAll()
					->sort(['startDate' => SORT_ASC])
					->first();

				if($eFinancialYearFirst === NULL) {
					return TRUE;
				}

				return ($endDate >= $eFinancialYearFirst['startDate']);

			});

		$unresumed = function(?float $amount, \PropertyList $l): bool {

			if((float)$amount === 0.0) {
				return TRUE;
			}

			// build() ne pose pas une propriété qu'il refuse : un élément neuf dont la date de reprise
			// vient d'être refusée, ou n'est pas dans la liste construite, ne la porte pas.
			if($l->isBuilt('resumeDate') or $this->exists()) {
				return ($this['resumeDate'] !== NULL);
			}

			return TRUE;

		};

		$l->property('excessAmortization')
			->addAfterCheck('unresumed', $unresumed);

		$l->property('economicAmortization')
			->addAfterCheck('notAllowed', function(?float $economicAmortization, \PropertyList $l): bool {

				if($l->isBuilt('economicMode') === FALSE) {
					return TRUE;
				}

				return ($this['economicMode'] !== Asset::WITHOUT or $economicAmortization === 0.0);

			})
			->addAfterCheck('inconsistent', function(?float $economicAmortization, \PropertyList $l): bool {

				if($l->isBuilt('value') === FALSE or $l->isBuilt('residualValue') === FALSE) {
					return TRUE;
				}

				return round($this['value'] - $this['residualValue'], 2) >= $economicAmortization;

			})
			// Le cumul fiscal repris retranche l'excédent réintégré et pas encore déduit (`AmortizationLib::getResumedAmortization()`),
			// que seule la cession partielle pose, sur la part conservée qu'elle crée : il ne peut pas devenir négatif.
			->addAfterCheck('reintegrated', function(?float $economicAmortization): bool {

				if($this->exists() === FALSE) {
					return TRUE;
				}

				return round((float)$economicAmortization + (float)$this['excessAmortization'] - (float)$this['excessRecovery'], 2) >= (float)$this['reintegratedAmortization'];

			})
			->addAfterCheck('unresumed', $unresumed);

		// Le cumul d'avant le réputé et la date où celui-ci reprend ne valent que pour une fiche qui les accepte
		// (acceptFiscalAmortizationBefore()). Ailleurs, le formulaire ne les montre pas : une valeur restée dans un
		// champ caché, après un changement de date, s'efface au lieu de refuser un champ que la page ne montre plus.
		// La reprise est la seule condition qui refuse au lieu d'effacer : le formulaire de création montre les
		// deux blocs, et une fiche ne peut porter à la fois sa reprise et un cumul d'avant le réputé.
		$isFiscalAmortizationBeforeAccepted = function(Asset $eAssetBuilt, \PropertyList $l): bool {

			if(
				$eAssetBuilt->isKnown('accountLabel', $l) === FALSE or
				$l->isBuilt('acquisitionDate') === FALSE or
				$l->isBuilt('startDate') === FALSE
			) {
				return FALSE;
			}

			// La reprise se juge à part (`resumed`), qui refuse au lieu d'effacer
			$eAsset = new Asset([
				'accountLabel' => $eAssetBuilt['accountLabel'],
				'resumeDate' => NULL,
				'fiscalAmortizationBefore' => NULL,
				'acquisitionDate' => $eAssetBuilt['acquisitionDate'],
				'startDate' => $eAssetBuilt['startDate'],
			]);

			return $eAsset->acceptFiscalAmortizationBefore(\financialYear\FinancialYearLib::getFirstFinancialYear());

		};

		// La part conservée d'une cession partielle porte une reprise et le cumul de son bien d'origine, sans être
		// une fiche reprise (`acceptFiscalAmortizationBefore()`). Le cumul lu est celui de la base : l'étape `set`,
		// qui pose la valeur postée, vient après les étapes déclarées.
		$isResumed = function(Asset $eAssetBuilt, \PropertyList $l): bool {

			if($eAssetBuilt->exists()) {
				return ($eAssetBuilt['resumeDate'] !== NULL and $eAssetBuilt['fiscalAmortizationBefore'] === NULL);
			}

			return ($l->isBuilt('resumeDate') and $eAssetBuilt['resumeDate'] !== NULL);

		};

		$l->property('fiscalAmortizationBefore')
			->addAfterCheck('unexpected', function(?float &$fiscalAmortizationBefore, \PropertyList $l) use($isFiscalAmortizationBeforeAccepted): bool {

				if($isFiscalAmortizationBeforeAccepted($this, $l) === FALSE) {
					$fiscalAmortizationBefore = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('resumed', function(?float $fiscalAmortizationBefore, \PropertyList $l) use($isResumed): bool {
				return ($fiscalAmortizationBefore === NULL or $isResumed($this, $l) === FALSE);
			})
			->addAfterCheck('inconsistent', function(?float $fiscalAmortizationBefore, \PropertyList $l): bool {

				if($fiscalAmortizationBefore === NULL or $this->isKnown('value', $l) === FALSE) {
					return TRUE;
				}

				return ($fiscalAmortizationBefore <= (float)$this['value']);

			})
			// Les années du forfait n'ont pas de réputé connu : une fiche qui naît mise en service avant le micro-BA
			// en déclare le cumul. Une fiche déjà en base n'y est pas tenue, pour qu'une modification sans rapport ne
			// bloque pas les fiches créées avant le champ, que getReputed() laisse alors sur leur fiche. Une fiche
			// reprise non plus : sa reprise couvre les années d'avant, et `resumed` lui refuse ce cumul.
			->addAfterCheck('before2016', function(?float $fiscalAmortizationBefore, \PropertyList $l) use($isFiscalAmortizationBeforeAccepted, $isResumed): bool {

				if(
					$this->exists() or
					$fiscalAmortizationBefore !== NULL or
					$isResumed($this, $l) or
					$isFiscalAmortizationBeforeAccepted($this, $l) === FALSE
				) {
					return TRUE;
				}

				return (($this['startDate'] ?? $this['acquisitionDate']) >= AssetSetting::REPUTED_MICRO_FROM);

			});

		$l->property('reputedFrom')
			// La date se préremplit à l'ouverture du bloc : sans cumul, elle ne déclare rien
			->addAfterCheck('unexpected', function(?string &$reputedFrom, \PropertyList $l) use($isFiscalAmortizationBeforeAccepted): bool {

				if(
					$isFiscalAmortizationBeforeAccepted($this, $l) === FALSE or
					($l->isBuilt('fiscalAmortizationBefore') and $this['fiscalAmortizationBefore'] === NULL)
				) {
					$reputedFrom = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('missing', function(?string $reputedFrom, \PropertyList $l): bool {
				return ($reputedFrom !== NULL or $l->isBuilt('fiscalAmortizationBefore') === FALSE or $this['fiscalAmortizationBefore'] === NULL);
			})
			// Le réputé reprend entre la mise en service et le premier exercice, et jamais sous le forfait
			->addAfterCheck('outOfRange', function(?string $reputedFrom): bool {

				if($reputedFrom === NULL) {
					return TRUE;
				}

				$startDate = $this['startDate'] ?? $this['acquisitionDate'];

				return (
					$reputedFrom >= max($startDate, AssetSetting::REPUTED_MICRO_FROM) and
					$reputedFrom <= \financialYear\FinancialYearLib::getFirstFinancialYear()['startDate']
				);

			});

		$l->property('residualValue')
			->addAfterCheck('inconsistent', function(?float $residualValue, \PropertyList $l): bool {

				if($l->isBuilt('value') === FALSE) {
					return TRUE;
				}

				return ($this['value'] >= $residualValue);

			});

		$l->property('endedDate')
			// Une sortie se date dans n'importe quel exercice ouvert, et ses écritures avec elle (`dispose()`) : l'exercice
			// N se clôt souvent pendant que N + 1 est déjà ouvert, et la cession de N y reste à enregistrer.
			->addAfterCast('financialYear', function(?string $endedDate): bool {

				return ($endedDate !== NULL and \financialYear\FinancialYearLib::getOpenFinancialYearByDate($endedDate)->notEmpty());

			})
			// La clôture a écrit les dotations, les dépréciations et les états de l'exercice sans la sortie, et la
			// rouvrir ne change que son statut (`FinancialYearLib::reopen()`) : `closeDate` survit à la réouverture,
			// et c'est elle qui dit qu'une clôture a eu lieu (`FinancialYearLib::countClosings()`).
			->addAfterCheck('closed', function(?string $endedDate): bool {

				if($endedDate === NULL) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($endedDate);

				// Sans exercice ouvert, l'étape `financialYear` a déjà refusé la date
				if($eFinancialYear->empty()) {
					return TRUE;
				}

				return ($eFinancialYear->hasClosed() === FALSE);

			})
			// Une fiche reprise n'a pas de plan avant sa date de reprise, où son cumul repris s'arrête
			// (`AmortizationLib::resume()`) : sortie avant, elle doterait en négatif la période qui sépare les deux dates.
			->addAfterCheck('beforeResume', function(?string $endedDate): bool {

				return ($endedDate === NULL or $this['resumeDate'] === NULL or $endedDate >= $this['resumeDate']);

			})
			// Une vente exigible à la livraison dont le prix a été encaissé d'abord a sa TVA au 757 de
			// l'encaissement (article L. 214-2 du CIBS). Datée d'avant, la cession ferait livrer le bien avant
			// ce paiement, et sa TVA serait due plus tôt que l'écriture ne le dit.
			->addAfterCheck('beforeSale', function(?string $endedDate, \PropertyList $l, ?string $wrapper): bool {

				if($endedDate === NULL or $l->isBuilt('disposalReason') === FALSE or $this['disposalReason'] !== Asset::SALE) {
					return TRUE;
				}

				$cOperationSold = AssetLib::getDisposalProducts($this);

				if($cOperationSold->empty()) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($endedDate);

				if(AssetLib::isSaleChargeableOnDelivery($this, $eFinancialYear, $endedDate) === FALSE) {
					return TRUE;
				}

				$dateSold = max($cOperationSold->getColumn('date'));

				// Un `return FALSE` ne transmet au message que l'élément et la date postée : le jour de l'encaissement,
				// que le message nomme comme la consigne sous le champ, passe par l'exception
				if($endedDate < $dateSold) {
					throw new \FailException('asset\Asset::endedDate.beforeSale', ['dateSold' => $dateSold], $wrapper);
				}

				return TRUE;

			})
			// Un retrait fait passer le bien dans le patrimoine privé de l'exploitant, qu'une société n'a pas : elle
			// cède le bien à son associé, par la reprise. La forme juridique se lit sur l'exercice de la sortie,
			// celui qui la porte, et non sur la structure : une transformation en cours d'année la change d'un
			// exercice à l'autre.
			->addAfterCheck('withdrawalCompany', function(?string $endedDate, \PropertyList $l): bool {

				if($endedDate === NULL or $l->isBuilt('disposalReason') === FALSE or $this['disposalReason'] !== Asset::WITHDRAWAL) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($endedDate);

				// Sans exercice ouvert, l'étape `financialYear` a déjà refusé la date
				if($eFinancialYear->empty()) {
					return TRUE;
				}

				return $eFinancialYear->isIndividual();

			});

		$l->property('disposalReason')
			->addBeforeCast('associate', function(mixed &$disposalReason): bool {

				if($disposalReason === Asset::ASSOCIATE) {
					$disposalReason = Asset::SALE;
				}

				return TRUE;

			})
			->addAfterCheck('missing', function(?string $disposalReason): bool {

				return $disposalReason !== NULL;

			})
			// Le motif posté est refusé même hors de la liste proposée (`AssetLib::getDisposalReasons()`).
			->addAfterCheck('financial', function(?string $disposalReason): bool {

				return (
					$this->isFinancial() === FALSE or
					in_array($disposalReason, AssetSetting::FINANCIAL_DISPOSAL_REASONS_EXCLUDED, TRUE) === FALSE
				);

			});

		$l->property('amountSold')
			// Le champ reste posté même masqué : un montant saisi avant de choisir un motif qui n'en
			// attend pas est écarté ici, plutôt que refusé avec une erreur que l'écran n'explique pas.
			->addAfterCast('disposal', function(?float &$amountSold, \PropertyList $l): bool {

				if($l->isBuilt('disposalReason') and AssetLib::acceptDisposalAmount($this['disposalReason']) === FALSE) {
					$amountSold = NULL;
				}

				return TRUE;

			})
			->addAfterCheck('missing', function(?float $amountSold, \PropertyList $l): bool {

				if($l->isBuilt('disposalReason') === FALSE or AssetLib::requireDisposalAmount($this['disposalReason']) === FALSE) {
					return TRUE;
				}

				return $amountSold !== NULL;

			});

		// La date d'accord de l'assureur se construit à deux endroits : au panneau Céder, avec le motif et l'indemnité
		// de la sortie, et au rattachement du 757, sur une fiche déjà sortie (`AssetLib::buildIndemnity()`), où le
		// motif n'est pas construit et se lit sur la fiche.
		$l->property('indemnityDate')
			// Le champ reste posté même masqué : une date saisie sur un motif, une tenue ou un montant qui n'en
			// demandent pas est écartée ici, plutôt que refusée avec une erreur que l'écran n'explique pas.
			->addAfterCast('disposal', function(?string &$indemnityDate, \PropertyList $l): bool {

				if(
					$l->isBuilt('disposalReason') and
					AssetLib::isIndemnityWrittenOnDisposal($this) === FALSE
				) {
					$indemnityDate = NULL;
				}

				return TRUE;

			})
			->required(fn(\PropertyList $l): bool => (
				$l->isBuilt('disposalReason') and
				AssetLib::isIndemnityWrittenOnDisposal($this)
			))
			->addAfterCheck('beforeEnded', function(?string $indemnityDate): bool {

				return ($indemnityDate === NULL or $indemnityDate >= $this['endedDate']);

			})
			// La pièce de l'indemnité s'écrit à cette date, au panneau dans un exercice à l'engagement
			// (`AssetLib::writeSale()`), et la liasse la range dans l'exercice qui la contient : un exercice
			// clos a déjà sa déclaration.
			->addAfterCheck('financialYear', function(?string $indemnityDate, \PropertyList $l): bool {

				if($indemnityDate === NULL) {
					return TRUE;
				}

				$eFinancialYear = \financialYear\FinancialYearLib::getOpenFinancialYearByDate($indemnityDate);

				return (
					$eFinancialYear->notEmpty() and
					($l->isBuilt('disposalReason') === FALSE or $eFinancialYear->isAccrualEnabled())
				);

			});

		$l->property('vatRate')
			->addAfterCheck('missing', function(?float $vatRate): bool {

				return $vatRate !== NULL;

			});

		$l->property('thirdParty')
			->addAfterCast('disposal', function(?\thirdParty\ThirdParty &$eThirdParty, \PropertyList $l): bool {

				if($l->isBuilt('disposalReason') and AssetLib::acceptDisposalThirdParty($this['disposalReason']) === FALSE) {
					$eThirdParty = NULL;
				}

				return TRUE;

			});

	}
}
?>
