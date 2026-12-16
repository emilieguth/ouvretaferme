<?php
namespace proof;

/**
 * Les justificatifs d'une structure : un fichier déposé, rattaché ensuite à ce qui l'a payé ou
 * comptabilisé (opération bancaire, ligne de caisse, écriture).
 *
 * L'offre au moment du dépôt fixe jusqu'où le fichier se garde (`expiresAt`) : deux ans après le dépôt avec
 * Gestion, dix avec Pilotage (`ProofLib::hasLongStorage()`, D2), et le passage à Pilotage porte à dix ans
 * les fichiers déjà déposés (`extendStorage()`). Passé ce terme, il est effacé (`eraseExpired()`) ; le
 * justificatif reste avec son lien. OTF ne s'engage pas sur la conservation (R-27c).
 */
class ProofLib extends ProofCrud {

	use \Notifiable;

	/**
	 * Un dépôt fait depuis un dossier y est rangé dès sa création (DO-4). Aucun dépôt ne dit qui a payé :
	 * la saisie des écritures le demande, une fois la nature connue (« Payé par », `ProofUi::getWritingPayer()`).
	 */
	public static function getPropertiesCreate(?string $origin = NULL): array {

		// Le déposant qui ne voit pas la comptabilité ne range rien (R-32)
		if($origin === 'deposit') {
			return ['fileName'];
		}

		return ['fileName', 'folder'];

	}

	/**
	 * Le nom du fichier ne change que pendant le dépôt, quand la page 1 est retirée : il suit la nouvelle
	 * page 1, comme le type. Dans la fiche, un retrait de page le laisse tel quel (décision du 2026-10-06).
	 * Le nom donné par la structure a son propre geste, « Renommer » (R-40b).
	 */
	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['fileName'];
	}

	/**
	 * Le tiers de l'associé qui a déposé le justificatif, que lisent `acceptPayer()` et « Payé par ».
	 */
	public static function fillAssociate(Proof $eProof): void {

		$eProof['eThirdPartyAssociate'] = \thirdParty\ThirdPartyLib::getAssociateByUser($eProof['createdBy']);

	}

	/**
	 * Les champs de « Corriger », sous `acceptComplete()` comme sous `acceptModify()`, tirés de l'état
	 * du justificatif (G4-5) : libre, tous ; rattaché, les seules valeurs vides.
	 */
	public static function getPropertiesEditable(Proof $eProof, bool $isAccrual): array {

		return array_values(array_filter(
			array_merge(['direction', 'nature', 'thirdParty', 'siren', 'date', 'amount', 'amountDueForPayment', 'vatByRate', 'number'], $isAccrual ? ['dueDate'] : [], ['paymentMethod']),
			fn(string $property) => $eProof->acceptCorrectProperty($property)
		));

	}

	/**
	 * Les propriétés du formulaire qui ont une valeur à son ouverture : elles repartent en `filled[]`,
	 * et le serveur vide celle qu'on a vidée (`getPropertiesComplete()`). Un tiers sans élément est vide
	 * comme une colonne nulle, comme pour `acceptCorrectProperty()`.
	 */
	public static function getPropertiesFilled(Proof $eProof, array $properties): array {

		return array_values(array_filter(
			$properties,
			fn(string $property) => match($property) {
				'thirdParty' => $eProof['thirdParty']->notEmpty(),
				// Un SIREN douteux arrive vide (`ProofUi::p()`) : il ne compte pas pour prérempli
				'siren' => ($eProof->getSiren() !== NULL),
				default => ($eProof[$property] !== NULL),
			}
		));

	}

	/**
	 * Ce que le formulaire construit : ce qui est rempli, et ce qui était prérempli à l'ouverture
	 * (`filled[]`), qu'on peut vider (G4-5). Un champ vide à l'ouverture et laissé vide ne s'écrit pas,
	 * pour qu'une valeur lue pendant la saisie ne soit pas effacée (G2-1). Une valeur remplie hors des
	 * champs du formulaire se construit quand même, pour que l'étape `filled` la refuse : le POST se
	 * contourne.
	 */
	public static function getPropertiesComplete(Proof $eProof, array $input, bool $isAccrual): array {

		$propertiesFilled = array_intersect(
			is_array($input['filled'] ?? NULL) ? $input['filled'] : [],
			self::getPropertiesEditable($eProof, $isAccrual)
		);

		$properties = [];

		foreach(array_merge(['direction', 'nature', 'thirdParty', 'siren', 'date', 'amount', 'amountDueForPayment', 'vatByRate', 'number'], $isAccrual ? ['dueDate'] : [], ['paymentMethod']) as $property) {

			if($property === 'vatByRate') {
				$posted = FALSE;
				foreach((is_array($input['vatByRate'] ?? NULL) ? $input['vatByRate'] : []) as $rate) {
					if(is_array($rate) and ($rate['amount'] ?? '') !== '') {
						$posted = TRUE;
						break;
					}
				}
			} else {
				$posted = (($input[$property] ?? '') !== '');
			}

			if($posted or in_array($property, $propertiesFilled, TRUE)) {
				$properties[] = $property;
			}

		}

		// Un justificatif qui devient un mouvement d'espèces ou un avis de versement garde en base ce que sa
		// nature n'a pas, sans le construire : `acceptCorrectProperty()` le refuse dès que la nature construite
		// avant a changé, et il revient si la nature est rendue. Le sens d'un avis de versement ne se construit
		// pas non plus, `update()` le pose
		if(in_array('nature', $properties, TRUE)) {
			$nature = (($input['nature'] ?? '') !== '') ? $input['nature'] : NULL;
		} else {
			$nature = $eProof['nature'];
		}

		// La nature postée n'est construite qu'ensuite : une valeur hors de l'enum ne retire rien, `build()` la refusera
		$natureKnown = in_array($nature, Proof::model()->getPropertyEnum('nature'), TRUE) ? $nature : NULL;
		$propertiesOutside = Proof::getPropertiesOutsideNature($natureKnown);

		if(Proof::getNatureDirection($natureKnown) !== NULL) {
			$propertiesOutside[] = 'direction';
		}

		// Le versé ne se saisit que pour un relevé de versements, le net payé pour un bulletin de paie, et une
		// pièce qui change de nature les perd (`Proof::hasPaidAmountNature()`, étape `sign` de `nature`)
		if(Proof::hasPaidAmountNature($natureKnown) === FALSE) {
			$propertiesOutside[] = 'amountDueForPayment';
		}

		$properties = array_values(array_diff($properties, $propertiesOutside));

		if(in_array('amount', $properties, TRUE)) {
			$properties[] = 'currency';
		}

		return $properties;

	}

	// La conservation longue des justificatifs, que l'offre de la structure donne ou non. Sans le package des abonnements, elle est donnée.
	public static function acceptStorage(\structure\Structure $eStructure): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return TRUE;
		}

		return self::notify('acceptStorage', $eStructure)[0];

	}

	public static function acceptTrialDeposit(\structure\Structure $eStructure): bool {
		return (self::getTrialDepositMax($eStructure) === NULL);
	}

	/**
	 * Le plafond de dépôts de l'essai en cours quand il est atteint, NULL quand le dépôt passe (planche de l'essai,
	 * arbitrée le 14/11/2026). Le package des abonnements dit le début de l'essai et son plafond, le registre de
	 * sécurité compte les dépôts faits depuis, lecture comprise, un dépôt parti à la corbeille puis purgé compris :
	 * supprimer ne rend pas de place. Sans le package des abonnements, aucun essai ne borne le dépôt.
	 */
	public static function getTrialDepositMax(\structure\Structure $eStructure): ?int {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return NULL;
		}

		$eStructureOffer = \structure\StructureLib::getById($eStructure['id'], ['id', 'type', 'producerType']);
		$trial = self::notify('getTrialDeposit', $eStructureOffer)[0];

		if($trial === NULL) {
			return NULL;
		}

		return (\securing\LogLib::countByEvent(\securing\LogSetting::EVENT_PROOF_CREATE, $trial['start']) < $trial['max']) ? NULL : $trial['max'];

	}

	/**
	 * Le membre peut importer une vente, par les deux questions que posent déjà l'import et le bouton
	 * « Importer une vente » des ventes : créer une vente, et créer un document de l'import. Sans la
	 * commercialisation installée, l'import n'existe pas.
	 */
	public static function hasSalesImport(\structure\Structure $eStructure): bool {
		return (
			\structure\StructureSetting::hasCommercialisationApp() and
			new \selling\Sale(['structure' => $eStructure])->assertCreate() and
			new \external\Document()->assertCreate()
		);
	}

	/**
	 * La structure tient Pilotage le `$date`, gratuité comprise : la durée de conservation suit l'offre
	 * réelle de ce jour-là. Pas `acceptStorage()`, qui passe par la porte d'accès et juge au jour de l'horloge, quand
	 * la durée d'un fichier se juge au jour de son dépôt.
	 *
	 * La structure se relit avec ce que `getSoftware()` exige : un dépôt arrive par la page, la file,
	 * l'e-mail ou l'API, sans sélection commune, et la durée d'un fichier ne doit dépendre d'aucune.
	 */
	private static function hasLongStorage(\structure\Structure $eStructure, string $date): bool {

		if(\structure\StructureSetting::hasSubscriptionPackage() === FALSE) {
			return TRUE;
		}

		$eStructureOffer = \structure\StructureLib::getById($eStructure['id'], ['id', 'type', 'producerType']);

		return self::notify('hasLongStorage', $eStructureOffer, $date)[0];

	}

	/**
	 * La fin de conservation d'un fichier déposé le `$date` : `ProofSetting::STORAGE_YEARS` ans plus tard
	 * avec Pilotage, `ProofSetting::STORAGE_YEARS_MANAGEMENT` sinon (décidé le 2026-11-05).
	 */
	public static function getExpiresAt(\structure\Structure $eStructure, string $date): string {

		$years = self::hasLongStorage($eStructure, $date) ? ProofSetting::STORAGE_YEARS : ProofSetting::STORAGE_YEARS_MANAGEMENT;

		// Ramenée au dernier jour du mois quand il manque, comme `DATE_ADD()` dans `extendStorage()` : un
		// 29 février mènerait sinon au 1er mars, un jour plus tard que la même date rallongée en SQL.
		$dateFrom = new \DateTimeImmutable($date);
		$dateTo = $dateFrom->modify('+'.$years.' years');

		if($dateTo->format('m') !== $dateFrom->format('m')) {
			$dateTo = $dateTo->modify('last day of previous month');
		}

		return $dateTo->format('Y-m-d');

	}

	/**
	 * Le passage à Pilotage porte à `ProofSetting::STORAGE_YEARS` ans depuis leur dépôt les fichiers encore
	 * là, ceux déposés avec Gestion compris (décidé le 2026-11-05). Seule une date plus courte change : le
	 * retour à Gestion ne raccourcit rien, et une passe rejouée n'écrit plus rien.
	 *
	 * Écriture de masse : `self::update()` n'ajoute rien pour cette colonne, ni journal, ni rapprochement.
	 */
	public static function extendStorage(): void {

		$expiresAt = 'DATE_ADD(retentionDate, INTERVAL '.ProofSetting::STORAGE_YEARS.' YEAR)';

		Proof::model()
			->whereErasedAt(NULL)
			->where('expiresAt < '.$expiresAt)
			->update(['expiresAt' => new \Sql($expiresAt)]);

	}

	/**
	 * Vrai si le justificatif porte au moins un rattachement. Chaque appel rend une expression neuve :
	 * `existsSql()` consomme la requête qu'il cite, et ces requêtes partent de modèles neufs pour ne
	 * jamais vider le singleton d'une requête en cours.
	 *
	 * Le rattachement aux groupes `$hashesExcluded` ne compte pas : le point des dettes rattache au groupe
	 * qu'il écrit les justificatifs qu'il y constate, et doit continuer de les proposer pour les y
	 * rattacher de nouveau quand il réécrit ce groupe, comme ceux que la clôture d'un exercice précédent
	 * tenu en trésorerie a constatés et qui restent dus.
	 *
	 * @param list<string> $hashesExcluded
	 */
	public static function getAttachedSql(?string $date = NULL, array $hashesExcluded = []): \Sql {

		$mCashflow = new CashflowModel()->where('s1.proof', new \Sql('m1.id'));
		$mCash = new CashModel()->where('s1.proof', new \Sql('m1.id'));
		$mOperation = new OperationModel()
			->where('s1.proof', new \Sql('m1.id'))
			->where('s1.hash', 'NOT IN', $hashesExcluded, if: $hashesExcluded !== []);

		if($date !== NULL) {

			$mCashflow
				->join(new \bank\CashflowModel(), 's1.cashflow = s2.id')
				->where('s2.date', '<=', $date);

			$mCash
				->join(new \cash\CashModel(), 's1.cash = s2.id')
				->where('s2.date', '<=', $date);

			$mOperation
				->join(new \journal\OperationModel(), 's1.hash = s2.hash')
				->where('s2.date', '<=', $date);

		}

		$cited = [
			$mCashflow->existsSql(),
			$mCash->existsSql(),
			$mOperation->existsSql(),
		];

		return new \Sql('('.implode(' OR ', $cited).')', 'bool');

	}

	/**
	 * Vrai si une demande de remboursement de TVA cite le justificatif parmi ses factures (R-86) : envoyée,
	 * elle porte ce qu'elle a déclaré, et avant l'envoi, la facture se retire de la demande.
	 */
	public static function getDeclaredSql(): \Sql {

		return new \Sql(new \vat\DeclarationProofModel()->where('s1.proof', new \Sql('m1.id'))->existsSql(), 'bool');

	}

	/**
	 * Vrai si le justificatif a un rattachement, document d'une immobilisation compris : ce que montre
	 * l'onglet « Rattachés ». Un document d'immobilisation ne justifie aucune écriture, d'où
	 * `getAttachedSql()`, qui l'ignore, pour la couverture et les contrôles.
	 */
	public static function getAttachedOrAssetSql(): \Sql {

		return new \Sql('('.self::getAttachedSql().' OR '.new AssetModel()->where('s1.proof', new \Sql('m1.id'))->existsSql().')', 'bool');

	}

	/**
	 * Vrai pour un relevé bancaire parti dans les imports, qui vit dans l'onglet « Relevés » : traité sans être
	 * rapproché de rien, il ne compte pas parmi les rattachés. L'import qu'il a fait naître reste posé quand sa nature
	 * change : une facture corrigée depuis un relevé redevient à traiter (`Proof::isTodo()`).
	 */
	private static function getBankStatementSentSql(): \Sql {

		return new \Sql('(m1.bankImport IS NOT NULL AND m1.nature = '.Proof::model()->format(Proof::BANK_STATEMENT).')', 'bool');

	}

	/**
	 * Vrai si le justificatif reste à rattacher : sans rattachement, ni rangé dans un dossier (DO-3), ni
	 * document d'une immobilisation (IM-4), ni relevé bancaire parti dans les imports. Un contrat ou une carte
	 * grise ne justifie aucune opération, et ne compte pas parmi ce qui reste à traiter. Mêmes paramètres que
	 * `getAttachedSql()`.
	 */
	public static function getTodoSql(?string $date = NULL, array $hashesExcluded = []): \Sql {

		$cited = [
			'NOT '.self::getAttachedSql($date, $hashesExcluded),
			'm1.folder IS NULL',
			'NOT '.self::getBankStatementSentSql(),
			'NOT '.new AssetModel()->where('s1.proof', new \Sql('m1.id'))->existsSql(),
		];

		return new \Sql('('.implode(' AND ', $cited).')', 'bool');

	}

	/**
	 * Les justificatifs qui portent des échéances et que leur rattachement ne sort pas des propositions
	 * (`SuggestionLib::isCandidate()`) : ni rangés dans un dossier, ni documents d'une immobilisation. Que
	 * leur somme fasse encore le montant se lit sur l'élément (`Proof::getInstallments()`).
	 */
	public static function getInstallmentsSql(): \Sql {

		$cited = [
			'm1.nature IN ('.Proof::model()->format(Proof::PAYMENT_SCHEDULE).', '.Proof::model()->format(Proof::SOCIAL_CONTRIBUTION).')',
			'm1.installments IS NOT NULL',
			'm1.folder IS NULL',
			'NOT '.new AssetModel()->where('s1.proof', new \Sql('m1.id'))->existsSql(),
		];

		return new \Sql('('.implode(' AND ', $cited).')', 'bool');

	}

	/**
	 * Ce que compte la page Justificatifs : nouveaux, rattachés, un compte par dossier dans l'ordre DO-1,
	 * corbeille. Les dossiers n'ont qu'un onglet, « Dossiers », qui montre leurs cartes et leur somme
	 * (planche 20) ; chacun garde son adresse, qui l'ouvre sous cet onglet, comme les vues « Achats » et
	 * « Immobilisations », qui ne sont pas des dossiers. Un dossier libre s'ouvre sous le même onglet, à
	 * l'adresse `customFolder` qui porte son id. `VIEWS` est ce qu'une adresse peut demander, `TABS` ce
	 * qui se compte.
	 */
	const FOLDERS = [Proof::INSURANCE, Proof::PAYROLL, Proof::LOAN, Proof::LEASE];
	const TABS = ['todo', 'attached', 'statements', ...self::FOLDERS, 'trash'];
	const VIEWS = [...self::TABS, 'folders', 'purchases', 'assets', 'customFolder'];

	/** Les colonnes qui trient une liste (R-45), et le tri de « Nouveaux » quand il n'en demande pas (`Proof::getSortDefault()`). */
	const SORTS = ['name', 'date', 'createdAt', 'amount'];
	const SORT_DEFAULT = 'createdAt-';
	const TABS_HIDDEN_EMPTY = ['attached', 'statements', 'trash'];

	/**
	 * La fiche d'un justificatif porte, sous son contenu et son aperçu, la section de ses rapprochements. Les propositions sont des
	 * rattachements possibles et y vivent (décidé le 2026-10-22), comme le choix à la main, qui les suit
	 * (décidé le 2026-10-31). Elle existe donc dès que le justificatif peut se rattacher, et sinon tant
	 * qu'il a un rattachement ou une proposition à montrer, ou qu'une écriture porte sa pièce
	 * (`fillOperationsDocumented()`), même à la corbeille. Un relevé bancaire ne se rapproche de rien, ses mouvements
	 * partant dans les imports : la section ne s'y ouvre que pour ce qu'il porte déjà.
	 */
	public static function hasReadLinks(Proof $eProof): bool {

		if($eProof->isBankStatement()) {
			return ($eProof->hasLinksToShow() or $eProof['documented']);
		}

		return ($eProof->assertAttach() or $eProof->hasLinksToShow() or $eProof['documented']);

	}

	/**
	 * Une page d'un onglet, dans l'ordre du tri choisi, celui de l'onglet par défaut (`Proof::getSortDefault()`).
	 * `getFound()` donne la taille de l'onglet.
	 */
	public static function getByTab(string $tab, int $page, \Search $search, Folder $eFolder = new Folder()): \Collection {

		return self::applySearch(self::applyTab(Proof::model(), $tab, $eFolder), $search)
			->select(Proof::getSelection())
			->option('count')
			->sort(self::buildSort($search))
			->getCollection($page * ProofSetting::PROOFS_PER_PAGE, ProofSetting::PROOFS_PER_PAGE, index: 'id');

	}

	/**
	 * Un justificatif sans date ou sans montant va en fin de liste dans les deux sens (R-45) : ce qu'on
	 * cherche en triant est ce qui porte la valeur. Les ex aequo se départagent par le dépôt le plus récent.
	 */
	protected static function buildSort(\Search $search): \Sql {

		$then = ', m1.createdAt DESC, m1.id DESC';

		return $search->buildSort([
			'name' => fn(int $direction) => new \Sql(self::getNameSql().' '.self::getDirection($direction).$then),
			'date' => fn(int $direction) => new \Sql('m1.date IS NULL, m1.date '.self::getDirection($direction).$then),
			'amount' => fn(int $direction) => new \Sql('m1.amount IS NULL, m1.amount '.self::getDirection($direction).$then),
			'createdAt' => fn(int $direction) => new \Sql('m1.createdAt '.self::getDirection($direction).', m1.id '.self::getDirection($direction)),
		]);

	}

	protected static function getDirection(int $direction): string {

		return match($direction) {
			SORT_ASC => 'ASC',
			SORT_DESC => 'DESC',
		};

	}

	/**
	 * Le nom affiché (`ProofUi::getName()`) : le nom donné, sinon le tiers d'un justificatif lu, sinon le
	 * nom du fichier. Un nom de lecture sans tiers commence par sa nature, que la requête ne peut pas
	 * traduire : il se trie sur le nom du fichier.
	 */
	protected static function getNameSql(): string {

		$thirdParty = new \thirdParty\ThirdPartyModel()
			->select('name')
			->where('s1.id', new \Sql('m1.thirdParty'))
			->getSql();

		$hasValues = 'm1.reading = '.Proof::model()->format(Proof::READ).' OR m1.edited & '.Proof::AMOUNT;

		return 'COALESCE(m1.name, IF('.$hasValues.', COALESCE('.$thirdParty.', m1.thirdPartyName), NULL), m1.fileName)';

	}

	public static function fillList(\Collection $cProof, \Search $search, \Collection $cFolder, array $waitingProof): void {

		self::fillLinks($cProof);
		self::fillVatRequired($cProof);
		self::fillDocumented($cProof);
		self::fillListAfterLinks($cProof, $search, $cFolder, $waitingProof);

	}

	/**
	 * Ce que `fillList()` ajoute aux liens, à la TVA requise et à l'écriture documentée. Une action dont
	 * l'élément les porte déjà (`applyElement` de `proof.p.php`) complète sa ligne par là, sans la relire,
	 * et la ligne rendue reste celle de la liste. Chaque ligne redessinée passant par là, sa marque vers la
	 * page des rapprochements (`reconciliateWaiting`) s'y pose aussi, prise dans la répartition que la page
	 * a lue (`ReconciliateLib::getWaitingIds()`, table `proof`, vide sans le droit de la voir), NULL sans
	 * marque : un justificatif qui n'est plus à rattacher n'en a pas (`Proof::isTodo()`), par la règle de
	 * l'onglet « Nouveaux » que suit aussi la répartition (`SuggestionLib::getProposedBySource()`).
	 */
	public static function fillListAfterLinks(\Collection $cProof, \Search $search, \Collection $cFolder, array $waitingProof): void {

		self::fillExcerpts($cProof, $search);
		self::fillPurgeDates($cProof);
		self::fillFolders($cProof, $cFolder);
		self::fillLoans($cProof);
		self::fillSales($cProof);

		// Une ligne proposée a déjà été lue par la répartition (`ReconciliateLib::getWaitingIds()`), qui ne
		// rend que des identifiants : la répartition se lit aussi sans liste, et la liste aussi sans elle
		SuggestionLib::fillProofs($cProof);
		WritingLib::fillWritable($cProof);

		// La roue du rang nomme la suppression d'après l'offre, corbeille ou effacement (`ProofUi::getRowGestures()`)
		$acceptStorage = self::acceptStorage(\structure\Structure::getConnected());

		foreach($cProof as $eProof) {
			$eProof['reconciliateWaiting'] = $eProof->isTodo() ? ($waitingProof[$eProof['id']] ?? NULL) : NULL;
			$eProof['acceptStorage'] = $acceptStorage;
		}

	}

	/**
	 * Ce que dit un justificatif du dossier Emprunts de l'emprunt créé depuis lui, quand les emprunts sont
	 * ouverts (`loanLink`) : l'emprunt (`eLoan`), ou, s'il n'y en a pas, si l'on peut en créer un depuis ce
	 * document (`loanCreate`), et si ce geste dit qu'il accepte les CGU (`loanTos`) : le dossier Emprunts n'est pas lu
	 * au dépôt, c'est la création de l'emprunt qui envoie le document à la lecture.
	 */
	public static function fillLoans(\Collection $cProof): void {

		$cProofLoan = \loan\LoanSetting::acceptLinks(\structure\Structure::getConnected()) ?
			$cProof->find(fn(Proof $eProof) => $eProof['folder'] === Proof::LOAN) :
			new \Collection();

		$cLoan = \loan\ReadingLib::getLoansByProofs($cProofLoan);
		$create = ($cProofLoan->notEmpty() and new \loan\Reading(['purpose' => \loan\Reading::CREATE])->assertCreate());
		$tos = ($create and \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline()));

		foreach($cProof as $eProof) {

			$eProof['loanLink'] = ($cProofLoan->notEmpty() and $eProof['folder'] === Proof::LOAN);
			$eProof['eLoan'] = $cLoan->offsetExists($eProof['id']) ? $cLoan[$eProof['id']] : new \loan\Loan();
			$eProof['loanCreate'] = ($create and $eProof['loanLink'] and $eProof['eLoan']->empty() and $eProof->acceptCreateLoan());
			$eProof['loanTos'] = ($tos and $eProof['loanCreate']);

		}

	}

	/**
	 * Ce que dit un justificatif de la vente créée depuis lui dans l'import de ventes : le document de l'import
	 * (`eSaleDocument`, vide sans document ou quand le membre ne lit pas les ventes), ou, s'il n'y en a pas, si
	 * l'on peut la créer (`saleCreate`) et si ce geste dit qu'il accepte les CGU (`saleTos`). La création passe
	 * les portes de la page de l'import : `hasSalesImport()` et l'offre qui ouvre l'import, que la page ferme par
	 * `validateSoftware()`. Un document abandonné ne compte pas, et la vente se propose de nouveau.
	 */
	public static function fillSales(\Collection $cProof): void {

		$eStructure = \structure\Structure::getConnected();

		// Sans la commercialisation, les tables de l'import n'existent pas dans la base de la structure
		$read = (
			\structure\StructureSetting::hasCommercialisationApp() and
			$eStructure->canSelling()
		);

		$cDocument = $read ? \external\DocumentLib::getByProofs($cProof) : new \Collection();

		// Les portes de l'import ne se lisent que si un justificatif de la page est une vente à créer. L'offre qui
		// ouvre l'import est celle des justificatifs, que `acceptCreateSale()` demande déjà (`Proof::acceptCreate()`)
		$create = (
			$read and
			$cProof->find(fn(Proof $eProof) => $eProof->acceptCreateSale())->notEmpty() and
			self::hasSalesImport($eStructure)
		);
		$tos = ($create and \user\TosLib::isPendingForFeature(\user\ConnectionLib::getOnline()));

		foreach($cProof as $eProof) {

			$eProof['eSaleDocument'] = $cDocument->offsetExists($eProof['id']) ? $cDocument[$eProof['id']] : new \external\Document();
			$eProof['saleCreate'] = ($create and $eProof['eSaleDocument']->empty() and $eProof->acceptCreateSale());
			$eProof['saleTos'] = ($tos and $eProof['saleCreate']);

		}

	}

	/**
	 * Ce que propose le choix du dossier d'une ligne : les dossiers libres, et pour un justificatif rangé
	 * dans un dossier fixe, si l'en sortir le livrerait à `eraseExpired()` (DO-8). Une requête pour toute
	 * la collection.
	 */
	public static function fillFolders(\Collection $cProof, \Collection $cFolder): void {

		$cProofStored = $cProof->find(fn(Proof $eProof) => $eProof['folder'] !== NULL);
		$erasable = array_flip(self::getErasableOutsideFolder($cProofStored->getIds()));

		foreach($cProof as $eProof) {
			$eProof['cFolder'] = $cFolder;
			$eProof['isErasableOutsideFolder'] = array_key_exists($eProof['id'], $erasable);
		}

	}

	/**
	 * Le nombre de justificatifs de chaque onglet, indexé comme `TABS`, en une requête groupée par état,
	 * dossier et rattachement. Les onglets se recoupent : un justificatif rangé et rattaché se compte dans
	 * son dossier et dans « Rattachés », comme `applyTab()` les lit. Un relevé bancaire parti se compte dans
	 * « Relevés ». « Nouveaux » est le reste actif, sans dossier ni rattachement, ce que `getTodoSql()` dit sans
	 * document d'immobilisation, puisque `getAttachedOrAssetSql()` le compte.
	 */
	public static function countByTab(\Search $search): array {

		$counts = array_fill_keys(self::TABS, 0);

		$cProof = self::applySearch(new ProofModel(), $search)
			->select([
				'status',
				'folder',
				'isAttached' => self::getAttachedOrAssetSql(),
				'isStatement' => self::getBankStatementSentSql(),
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group(['status', 'folder', 'isAttached', 'isStatement'])
			->getCollection();

		foreach($cProof as $eProof) {

			if($eProof['status'] === Proof::DELETED) {
				$counts['trash'] += $eProof['count'];
				continue;
			}

			if($eProof['folder'] !== NULL) {
				$counts[$eProof['folder']] += $eProof['count'];
			}

			if($eProof['isAttached']) {
				$counts['attached'] += $eProof['count'];
			} else if($eProof['isStatement']) {
				$counts['statements'] += $eProof['count'];
			} else if($eProof['folder'] === NULL) {
				$counts['todo'] += $eProof['count'];
			}

		}

		return $counts;

	}

	/**
	 * Le nombre de justificatifs que trouve `$search`, corbeille comprise, chacun une fois : la somme des
	 * onglets de `countByTab()` compterait deux fois un justificatif rangé et rattaché.
	 */
	public static function countFound(\Search $search): int {

		return self::applySearch(new ProofModel(), $search)->count();

	}

	/**
	 * Le nombre de justificatifs de chaque dossier libre de `$cFolder`, indexé par son id, vide compris. Il
	 * reste hors de `countByTab()` : un justificatif d'un dossier libre se compte déjà dans « Nouveaux »
	 * ou « Rattachés » (DL-4), et la somme des onglets le compterait deux fois.
	 */
	public static function countByFolder(\Collection $cFolder, \Search $search): array {

		$counts = array_fill_keys($cFolder->getIds(), 0);

		if($counts === []) {
			return $counts;
		}

		$cProof = self::applySearch(self::applyCustomFolders(new ProofModel(), $cFolder), $search)
			->select([
				'customFolder',
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group('customFolder')
			->getCollection();

		foreach($cProof as $eProof) {
			$counts[$eProof['customFolder']['id']] = $eProof['count'];
		}

		return $counts;

	}

	/**
	 * Le nombre de documents du dossier que l'expert peut ouvrir, et celui des documents dont le fichier
	 * n'est pas conservé, que le dossier montre encore mais qui ne prouvent plus rien. Un dossier n'a pas
	 * d'exercice, et un contrat signé avant celui qu'on revoit le couvre encore (D-ASS-4, le
	 * 2026-10-17).
	 */
	public static function countInFolder(string $folder): array {

		return [
			'proofs' => self::applyTab(new ProofModel(), $folder)->whereErasedAt(NULL)->count(),
			'erased' => self::applyTab(new ProofModel(), $folder)->whereErasedAt('!=', NULL)->count(),
		];

	}

	/**
	 * Aucun onglet tant que tous sont vides : un « Nouveaux 0 » seul n'apprend rien sur un écran qui
	 * invite au premier dépôt (décidé le 2026-10-14). Les dossiers se comptent ensemble sous « Dossiers »,
	 * à la place du premier pour garder l'ordre des onglets, et montré même vide : ses cartes portent le
	 * dépôt dans chacun. Les rattachés et la corbeille vides n'ont d'onglet que s'ils sont ouverts : celui
	 * qu'on vient de vider reste à l'écran sur son état vide. « Dossiers » compte aussi les justificatifs
	 * des dossiers libres, `$customFolders`, et les factures reçues qu'une recherche trouve dans la vue
	 * « Achats », `$purchaseInvoicings` (`getTabInvoicings()`), que `countByTab()` ne compte pas : une
	 * recherche vide ailleurs y renvoie quand elle y trouve, même si l'onglet ne montre pas son compte
	 * (`ProofUi::getTabs()`).
	 */
	public static function getTabsShown(array $counts, string $tabOpen = '', int $customFolders = 0, int $purchaseInvoicings = 0): array {

		if(array_sum($counts) + $purchaseInvoicings === 0) {
			return [];
		}

		$tabs = [];

		foreach($counts as $tab => $count) {

			if($tab === self::FOLDERS[0]) {
				$tabs['folders'] = array_sum(array_intersect_key($counts, array_flip(self::FOLDERS))) + $customFolders + $purchaseInvoicings;
			} else if(in_array($tab, self::FOLDERS, TRUE)) {
				continue;
			} else if($count > 0 or $tab === $tabOpen or in_array($tab, self::TABS_HIDDEN_EMPTY, TRUE) === FALSE) {
				$tabs[$tab] = $count;
			}

		}

		return $tabs;

	}

	/**
	 * Ce que la fiche de la page porte (`ProofUi::getRecord()`), sous les noms de ses paramètres : la page la rend, et
	 * les gestes qui changent l'un de ses faits la redessinent. L'adresse de dépôt est la suivante dès qu'elle est née
	 * (E-1c), et la lecture la crée au besoin. `hasProofs` compte les justificatifs hors de la corbeille, ceux que
	 * l'archive emporte. `$deposit` dit si l'écran dépose dans « Nouveaux » par la fiche.
	 */
	public static function getRecord(\structure\Structure $eStructure, bool $deposit): array {

		$eProofAddress = \company\ProofAddressLib::getCurrent($eStructure);
		\company\ProofAddressLib::fillTosFeature($eStructure, $eProofAddress);

		return [
			'eProofAddress' => $eProofAddress,
			'hasProofs' => Proof::model()
				->whereStatus('!=', Proof::DELETED)
				->exists(),
			'canCreateFolder' => new Folder()->assertCreate(),
			'deposit' => $deposit,
		];

	}

	/**
	 * Si le geste qui vient de finir a changé un fait de la fiche (`getRecord()`) : « Télécharger une archive » paraît avec le
	 * premier justificatif hors de la corbeille et part avec le dernier, les onglets paraissent avec le premier
	 * justificatif et partent avec le dernier, corbeille comprise. Un dépôt (`create`) ajoute un justificatif hors de
	 * la corbeille, une suppression (`delete`) en retire un, qu'il disparaisse ou parte à la corbeille avec sa dernière
	 * page, une suppression définitive (`purge`) en retire un de la corbeille. L'adresse ne change par aucun geste de la liste.
	 */
	public static function hasRecordChanged(string $change): bool {

		return match($change) {
			'create' => Proof::model()->whereStatus('!=', Proof::DELETED)->count() === 1,
			'delete' => Proof::model()->whereStatus('!=', Proof::DELETED)->exists() === FALSE,
			'purge' => Proof::model()->exists() === FALSE,
		};

	}

	/**
	 * Si la vue est un dossier ouvert, fixe ou libre, ou la vue « Achats » : son dépôt range dans le dossier, et celui de
	 * la fiche, qui dépose dans « Nouveaux », s'efface devant lui.
	 */
	public static function isFolder(string $tab): bool {
		return (in_array($tab, self::FOLDERS, TRUE) or in_array($tab, ['customFolder', 'purchases'], TRUE));
	}

	/** Les onglets d'une recherche, dossiers libres compris, quand la page n'a pas déjà compté chaque onglet. */
	public static function getTabs(\Search $search, string $tabOpen = ''): array {
		return self::getTabsShown(self::countByTab($search), $tabOpen, array_sum(self::countByFolder(FolderLib::getAll(), $search)), self::getTabInvoicings($search, self::countPurchaseInvoicings($search)));
	}

	/**
	 * L'onglet qui porte une vue : un dossier ouvert, fixe ou libre, comme les vues « Achats » et
	 * « Immobilisations », reste sous « Dossiers ».
	 */
	public static function getTabShown(string $view): string {

		return (in_array($view, self::FOLDERS, TRUE) or in_array($view, ['purchases', 'assets', 'customFolder'], TRUE)) ? 'folders' : $view;

	}

	/**
	 * Les cartes de l'étagère : pour chaque dossier, ses derniers dépôts, autant qu'une carte en montre.
	 * Le total de chaque dossier est celui de `countByTab()`, déjà compté pour les onglets. Une carte ne
	 * montre que le nom, le picto, celui de son origine (e-mail ou API) et la date de dépôt : la
	 * sélection de la liste, qui calcule les rattachements de chaque ligne, n'y servirait à rien.
	 */
	public static function getByFolders(\Search $search): \Collection {

		$ccProof = new \Collection();

		foreach(self::FOLDERS as $folder) {

			$ccProof[$folder] = self::applySearch(self::applyTab(new ProofModel(), $folder), $search)
				->select(['id', ...Proof::getNameSelection(), 'type', 'files', 'email', 'createdAt', 'createdBy'])
				->sort([
					'createdAt' => SORT_DESC,
					'id' => SORT_DESC
				])
				->getCollection(0, ProofSetting::FOLDER_PREVIEW, index: 'id');

		}

		return $ccProof;

	}

	/**
	 * Les cartes des dossiers libres, comme celles des dossiers fixes, indexées par l'id du dossier. Les
	 * dossiers libres sont autant que la structure en crée : une seule requête les lit tous, et chaque
	 * carte garde ses derniers dépôts, autant qu'une carte en montre.
	 */
	public static function getByCustomFolders(\Collection $cFolder, \Search $search): \Collection {

		$ccProof = new \Collection();

		foreach($cFolder as $eFolder) {
			$ccProof[$eFolder['id']] = new \Collection();
		}

		if($cFolder->empty()) {
			return $ccProof;
		}

		$cProof = self::applySearch(self::applyCustomFolders(new ProofModel(), $cFolder), $search)
			->select(['id', ...Proof::getNameSelection(), 'type', 'files', 'email', 'createdAt', 'createdBy', 'customFolder'])
			->sort([
				'createdAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection();

		foreach($cProof as $eProof) {

			$cProofFolder = $ccProof[$eProof['customFolder']['id']];

			if($cProofFolder->count() < ProofSetting::FOLDER_PREVIEW) {
				$cProofFolder[$eProof['id']] = $eProof;
			}

		}

		return $ccProof;

	}

	/**
	 * L'onglet de la liste où vit le justificatif, pour que la fiche dise ce que dit la liste (R-55) : la
	 * corbeille, puis son dossier, puis les rattachés, sur les prédicats d'`applyTab()`. Un justificatif
	 * rangé et rattaché vit dans les deux onglets, et la fiche nomme son dossier, que l'utilisateur a choisi.
	 */
	public static function getTab(Proof $eProof): string {

		$eProof->expects(['status', 'folder']);

		if($eProof['status'] === Proof::DELETED) {
			return 'trash';
		}

		if($eProof['folder'] !== NULL) {
			return $eProof['folder'];
		}

		$eProofTab = Proof::model()
			->select([
				'isAttached' => self::getAttachedOrAssetSql(),
				'isStatement' => self::getBankStatementSentSql(),
			])
			->whereId($eProof['id'])
			->get();

		if($eProofTab['isAttached']) {
			return 'attached';
		} else if($eProofTab['isStatement']) {
			return 'statements';
		} else {
			return 'todo';
		}

	}

	public static function applyTab(ProofModel $mProof, string $tab, Folder $eFolder = new Folder()): ProofModel {

		return match($tab) {
			'todo' => $mProof
				->whereStatus(Proof::ACTIVE)
				->where(self::getTodoSql()),
			'attached' => $mProof
				->whereStatus(Proof::ACTIVE)
				->where(self::getAttachedOrAssetSql()),
			'statements' => $mProof
				->whereStatus(Proof::ACTIVE)
				->where(self::getBankStatementSentSql()),
			'trash' => $mProof
				->whereStatus(Proof::DELETED),
			Proof::INSURANCE, Proof::PAYROLL, Proof::LOAN, Proof::LEASE => $mProof
				->whereStatus(Proof::ACTIVE)
				->whereFolder($tab),
			'customFolder' => self::applyCustomFolders($mProof, new \Collection([$eFolder['id'] => $eFolder])),
			'purchases' => self::applyPurchases($mProof),
		};

	}

	/**
	 * Une page de la vue « Achats » (AC-2, AC-3) : les justificatifs d'achat et les factures électroniques
	 * reçues en une seule liste, par date de dépôt ou de réception, les plus récents d'abord. La page `$page`
	 * de `$number` lignes se trouve dans les `($page + 1) × $number` premières lignes de chaque source :
	 * chacune se lit jusque-là, puis les deux se fusionnent et se découpent. La liste mêle des
	 * justificatifs et des factures, dont les ids se recouvrent : ce n'est pas une `Collection`.
	 */
	public static function getPurchases(\Search $search, int $page, int $number): array {

		$limit = ($page + 1) * $number;

		$cProof = self::applySearch(self::applyTab(new ProofModel(), 'purchases'), $search)
			->select(Proof::getSelection())
			->sort([
				'createdAt' => SORT_DESC,
				'id' => SORT_DESC
			])
			->getCollection(0, $limit, index: 'id');

		$cInvoicing = self::hasPurchaseInvoicings($search) ?
			\invoicing\InvoicingLib::getReceived(self::applyPurchaseInvoicings($search), $limit) :
			new \Collection();

		$purchases = array_merge(iterator_to_array($cProof, FALSE), iterator_to_array($cInvoicing, FALSE));

		usort($purchases, fn(Proof|\invoicing\Invoicing $e1, Proof|\invoicing\Invoicing $e2) => strcmp($e2['createdAt'], $e1['createdAt']));

		return array_slice($purchases, $page * $number, $number);

	}

	/** Les justificatifs d'une page de la vue « Achats », que `fillList()` complète comme ceux d'un onglet. */
	public static function getPurchaseProofs(array $purchases): \Collection {

		$cProof = new \Collection();

		foreach($purchases as $purchase) {
			if($purchase instanceof Proof) {
				$cProof[$purchase['id']] = $purchase;
			}
		}

		return $cProof;

	}

	public static function countPurchases(\Search $search): int {
		return self::countPurchaseProofs($search) + self::countPurchaseInvoicings($search);
	}

	public static function countPurchaseProofs(\Search $search): int {
		return self::applySearch(self::applyTab(new ProofModel(), 'purchases'), $search)->count();
	}

	/** Les factures reçues de la vue « Achats », qui ne sont dans aucun onglet (`getTabsShown()`). */
	public static function countPurchaseInvoicings(\Search $search): int {
		return self::hasPurchaseInvoicings($search) ? self::applyPurchaseInvoicings($search)->count() : 0;
	}

	/**
	 * Les factures reçues que comptent les onglets : celles qu'une recherche trouve, pour qu'elle ouvre la vue
	 * quand elle ne trouve qu'elles. Sans recherche, elles ne comptent pas, et une structure qui n'a encore
	 * rien déposé garde l'écran du premier dépôt même si elle a reçu des factures (décidé le 2026-10-14,
	 * puis le 2026-10-23).
	 */
	public static function getTabInvoicings(\Search $search, int $purchaseInvoicings): int {
		return $search->empty() ? 0 : $purchaseInvoicings;
	}

	/**
	 * Les justificatifs de la vue « Achats ». Le sens d'achat ne se croit que lu, avec sa nature, ou donné
	 * par l'utilisateur : un justificatif encore en lecture porte le sens par défaut de la colonne, qui ne
	 * dit rien (AC-2, AC-4). La condition s'écrit sans alias, parce qu'elle sert aussi citée par
	 * `applyPurchaseInvoicings()`, sous un autre préfixe.
	 */
	public static function applyPurchases(ProofModel $mProof): ProofModel {

		return $mProof
			->whereStatus(Proof::ACTIVE)
			->whereDirection(Proof::IN)
			->whereFolder(NULL)
			->or(
				// Lu comme une facture, un avoir, un ticket ou un appel de cotisations : un autre document n'est pas un achat (`Proof::isOther()`)
				fn() => $this->whereReading(Proof::READ)->whereNature('IN', [Proof::INVOICE, Proof::CREDIT_NOTE, Proof::RECEIPT, Proof::SOCIAL_CONTRIBUTION]),
				fn() => $this->whereEdited('LIKE', Proof::DIRECTION)
			);

	}

	/** Une nature cherchée est celle d'un justificatif lu, qu'une facture électronique ne porte pas. */
	private static function hasPurchaseInvoicings(\Search $search): bool {

		return ($search->get('nature') === NULL);

	}

	/**
	 * Les factures électroniques reçues de la vue « Achats », sous la recherche de la liste, par ce qu'elle
	 * cherche aussi sur un justificatif : le tiers, le numéro, le montant et la date. Celle que porte déjà
	 * un justificatif de la vue ne revient pas, la ligne du justificatif la montrant
	 * (`ProofUi::getMatchState()`) ; portée par un justificatif rangé ailleurs, elle reste, faute de quoi
	 * elle disparaîtrait des deux côtés.
	 */
	private static function applyPurchaseInvoicings(\Search $search): \invoicing\InvoicingModel {

		$mInvoicing = \invoicing\InvoicingLib::applyReceived(new \invoicing\InvoicingModel())
			->where('NOT '.self::applyPurchases(new ProofModel())
				->where('s1.invoicing', new \Sql('m1.id'))
				->existsSql())
			// Une facture reçue se range au mois de sa réception, comme un justificatif au mois de son dépôt
			->whereCreatedAt('LIKE', $search->get('deposit').'-%', if: $search->get('deposit') !== NULL)
			->whereDate('LIKE', $search->get('document').'-%', if: $search->get('document') !== NULL);

		$text = $search->get('text');

		if($text === '') {
			return $mInvoicing;
		}

		$wheres = [
			fn() => $this->whereNumber('LIKE', '%'.$text.'%'),
			fn() => $this->whereSeller('IN', new \thirdParty\ThirdPartyModel()->select('id')->whereName('LIKE', '%'.$text.'%')->getSql()),
		];

		$amount = self::getAmountSearchSql('m1.priceIncludingVat', $search);

		if($amount !== NULL) {
			$wheres[] = fn() => $this->where($amount);
		}

		if($search->get('date') !== NULL) {
			$wheres[] = fn() => $this->whereDate('LIKE', $search->get('date'));
			$wheres[] = fn() => $this->whereCreatedAt('LIKE', $search->get('date').' %');
		}

		return $mInvoicing->or(...$wheres);

	}

	/** Les justificatifs des dossiers libres de `$cFolder` : l'onglet d'un dossier ouvert, ses cartes et leurs comptes. */
	public static function applyCustomFolders(ProofModel $mProof, \Collection $cFolder): ProofModel {

		return $mProof
			->whereStatus(Proof::ACTIVE)
			->whereCustomFolder('IN', $cFolder);

	}

	/**
	 * Les justificatifs qu'on peut rattacher à une ligne, pour le panneau ouvert depuis elle : ceux à
	 * rattacher d'abord, puis ceux déjà rattachés ailleurs, les derniers dépôts en tête. `$linked` est
	 * la condition qui dit qu'un justificatif porte déjà la ligne : il n'est plus proposé.
	 */
	public static function getAttachable(\Sql $linked, \Search $search, array $excluded = [], ?\Sql $default = NULL, ?\Sql $relevance = NULL): \Collection {

		$sort = ['attached' => new \Sql(self::getAttachedSql().' ASC')];

		if($relevance !== NULL) {
			$sort['relevance'] = $relevance;
		}

		$sort['createdAt'] = SORT_DESC;
		$sort['id'] = SORT_DESC;

		return self::applyAttachable(self::applySearch(Proof::model(), $search), $linked, $excluded)
			->select(Proof::getSelection())
			->where($default, if: $default !== NULL)
			->sort($sort)
			->getCollection(0, ProofSetting::CANDIDATES, index: 'id');

	}

	public static function applyAttachable(ProofModel $mProof, \Sql $linked, array $excluded): ProofModel {

		return $mProof
			->whereStatus(Proof::ACTIVE)
			->where('NOT '.$linked)
			->whereId('NOT IN', $excluded, if: ($excluded !== []));

	}

	/**
	 * Les mois où la structure a déposé un justificatif, corbeille comprise, en `AAAA-MM`, les plus récents
	 * d'abord : ceux que la recherche propose comme mois de dépôt.
	 */
	public static function getDepositMonths(): array {

		return Proof::model()
			->select([
				'month' => new \Sql('SUBSTRING(createdAt, 1, 7)')
			])
			->group('month')
			->sort(['month' => SORT_DESC])
			->getCollection()
			->getColumn('month');

	}

	/**
	 * Les mois que portent les dates des justificatifs, corbeille comprise, en `AAAA-MM`, les plus récents
	 * d'abord : ceux que la recherche propose comme date du justificatif. Un justificatif sans date lue n'en
	 * donne aucun.
	 */
	public static function getDocumentMonths(): array {

		return Proof::model()
			->select([
				'month' => new \Sql('SUBSTRING(date, 1, 7)')
			])
			->whereDate('!=', NULL)
			->group('month')
			->sort(['month' => SORT_DESC])
			->getCollection()
			->getColumn('month');

	}

	/** Les justificatifs dont le nom donné ou le nom de fichier contient la frappe, que l'omnibox ouvre directement : les plus récents d'abord. */
	public static function getByName(string $text): \Collection {

		if($text === '') {
			return new \Collection();
		}

		return Proof::model()
			->select(['id', ...Proof::getNameSelection()])
			->or(
				fn() => $this->whereName('LIKE', '%'.$text.'%'),
				fn() => $this->whereFileName('LIKE', '%'.$text.'%'),
			)
			->sort(['createdAt' => SORT_DESC, 'id' => SORT_DESC])
			->getCollection(0, ProofSetting::OMNIBOX_FILES_MAX);

	}

	public static function applySearch(ProofModel $mProof, \Search $search): ProofModel {

		$mProof->whereNature($search->get('nature'), if: $search->get('nature') !== NULL);
		$mProof->whereCreatedAt('LIKE', $search->get('deposit').'-%', if: $search->get('deposit') !== NULL);
		$mProof->whereDate('LIKE', $search->get('document').'-%', if: $search->get('document') !== NULL);

		$text = $search->get('text');

		if($text === '') {
			return $mProof;
		}

		$assetSearched = self::getAssetSearchedSql($text);

		$wheres = [
			fn() => $this->whereName('LIKE', '%'.$text.'%'),
			fn() => $this->whereFileName('LIKE', '%'.$text.'%'),
			fn() => $this->whereThirdPartyName('LIKE', '%'.$text.'%'),
			fn() => $this->whereNumber('LIKE', '%'.$text.'%'),
			fn() => $this->whereThirdParty('IN', new \thirdParty\ThirdPartyModel()->select('id')->whereName('LIKE', '%'.$text.'%')->getSql()),
			fn() => $this->where($assetSearched),
		];

		$match = self::getTextMatch($text);

		if($match !== NULL) {
			$wheres[] = fn() => $this->where($match);
		}

		$amount = self::getAmountSearchSql('m1.amount', $search);

		// Un montant tapé trouve aussi celui que le paiement règle (`Proof::getAmountCompared()`), le net d'un
		// bulletin de paie ou le reste à régler, que le panneau de rattachement montre à la place du total
		if($amount !== NULL) {
			$amountCompared = self::getAmountSearchSql(CandidateLib::getAmountComparedSql('m1'), $search);
			$wheres[] = fn() => $this->where($amount);
			$wheres[] = fn() => $this->where($amountCompared);
		}

		// Une date tapée cherche le document et le dépôt : la liste ne montre que la date de dépôt
		if($search->get('date') !== NULL) {
			$wheres[] = fn() => $this->whereDate('LIKE', $search->get('date'));
			$wheres[] = fn() => $this->whereCreatedAt('LIKE', $search->get('date').' %');
		}

		return $mProof->or(...$wheres);

	}

	/**
	 * Le nom d'une immobilisation trouve ses justificatifs, que la liste montre sous le libellé de
	 * l'écriture et non sous le nom du bien : ceux de la vue « Immobilisations », par les mêmes chemins
	 * (`AssetLib::getPathModels()`).
	 */
	private static function getAssetSearchedSql(string $text): \Sql {

		$models = AssetLib::getPathModels('s', fn(\ModuleModel $m, string $asset) => $m
			->where('s1.proof', new \Sql('m1.id'))
			->where($asset.'.description', 'LIKE', '%'.$text.'%'));

		return new \Sql('('.implode(' OR ', array_map(fn(\ModuleModel $m) => $m->existsSql(), $models)).')');

	}

	private static function getTextMatch(string $text): ?string {

		$words = self::getWords($text);

		if($words === []) {
			return NULL;
		}

		$keywords = array_map(fn(string $word) => '*'.$word.'*', $words);

		return 'MATCH(m1.text) AGAINST ('.Proof::model()->format(implode(' ', $keywords)).' IN BOOLEAN MODE) > 0';

	}

	// L'index FULLTEXT ignore les mots de moins de trois lettres (`innodb_ft_min_token_size`) : les
	// chercher dans le texte lu ne trouverait rien, et les marquer surlignerait chaque « de ».
	private static function getWords(string $text): array {

		$text = trim(preg_replace('/[+\-><\(\)~*\"@%]+/', ' ', $text));

		return array_values(array_filter(preg_split('/\s+/u', $text), fn(string $word) => mb_strlen($word) >= 3));

	}

	public static function fillExcerpts(\Collection $cProof, \Search $search): void {

		$pattern = self::getExcerptPattern($search->get('text'));

		foreach($cProof as $eProof) {
			$eProof['excerpt'] = ($pattern === NULL) ? NULL : self::getExcerpt($eProof['text'], $pattern);
		}

	}

	const EXCERPT_AROUND = 40;

	// La collation de l'index ignore casse et accents, et le MATCH ne trouve un terme qu'en début de
	// mot : le marquage doit trouver les mêmes mots.
	private static function getExcerptPattern(string $text): ?string {

		$words = self::getWords($text);

		if($words === []) {
			return NULL;
		}

		$classes = [
			'a' => '[aàâäáã]', 'e' => '[eéèêë]', 'i' => '[iîïíì]', 'o' => '[oôöóò]',
			'u' => '[uùûüú]', 'c' => '[cç]', 'n' => '[nñ]', 'y' => '[yÿ]',
		];

		$bases = [
			'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
			'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
			'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ì' => 'i',
			'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ò' => 'o',
			'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
			'ç' => 'c', 'ñ' => 'n', 'ÿ' => 'y',
		];

		$alternatives = [];

		foreach($words as $word) {

			$word = strtr(mb_strtolower($word), $bases);

			$alternative = '';

			foreach(mb_str_split($word) as $character) {
				$alternative .= $classes[$character] ?? preg_quote($character, '/');
			}

			$alternatives[] = $alternative;

		}

		return '/(?<![\\pL\\pN])('.implode('|', $alternatives).')/iu';

	}

	private static function getExcerpt(?string $text, string $pattern): ?array {

		if($text === NULL) {
			return NULL;
		}

		// Le texte lu est le markdown de la lecture : titres, gras et tableaux se lisent sans leur balisage.
		$text = preg_replace([
			'/^[ \t]*#{1,6}[ \t]+/mu',
			'/^[ \t|:\-]*-{3,}[ \t|:\-]*$/mu',
			'/\*\*|__|\|/u',
		], ['', '', ' '], $text);

		$text = trim(preg_replace('/\s+/u', ' ', $text));

		if(preg_match($pattern, $text, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return NULL;
		}

		$length = mb_strlen($text);
		$position = mb_strlen(substr($text, 0, $match[0][1]));

		$start = max(0, $position - self::EXCERPT_AROUND);
		$end = min($length, $position + mb_strlen($match[0][0]) + self::EXCERPT_AROUND);

		$excerpt = mb_substr($text, $start, $end - $start);

		$matchStart = $position - $start;
		$matchEnd = $matchStart + mb_strlen($match[0][0]);

		if($start > 0) {

			$space = mb_strpos($excerpt, ' ');

			if($space !== FALSE and $space < $matchStart) {
				$excerpt = mb_substr($excerpt, $space + 1);
				$matchEnd -= $space + 1;
			}

		}

		if($end < $length) {

			$space = mb_strrpos($excerpt, ' ');

			if($space !== FALSE and $space >= $matchEnd) {
				$excerpt = mb_substr($excerpt, 0, $space);
			}

		}

		$segments = [];

		foreach(preg_split($pattern, $excerpt, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
			$segments[] = [
				'text' => $part,
				'mark' => (preg_match($pattern, $part) === 1),
			];
		}

		return [
			'segments' => $segments,
			'before' => ($start > 0),
			'after' => ($end < $length),
		];

	}

	/**
	 * Ce que dit une recherche de candidats, tapée dans un seul champ : un texte cherché dans le
	 * libellé, et, quand il s'y prête, un montant cherché au signe près (une dépense saisie sans son
	 * moins) ou une date en jj/mm ou jj/mm/aaaa. Une ligne est candidate dès qu'une des trois
	 * correspond. La nature, posée à part par l'omnibox de la liste, filtre en plus du texte (R-08c).
	 */
	public static function getSearch(string $search, ?string $nature = NULL, ?string $sort = NULL, string $tab = 'todo', ?string $deposit = NULL, ?string $document = NULL): \Search {

		$search = trim($search);

		// `\Search` tient « 0 » pour vide, comme `empty()` : le texte s'efface alors ici, pour que les
		// requêtes, qui testent `=== ''`, posent la même question que l'écran et ne filtrent pas ce
		// que la liste annonce comme sans recherche
		if(new \Search(['text' => $search])->isFiltered('text') === FALSE) {
			$search = '';
		}

		// Un montant tapé est le début d'un montant : « 117 » couvre 117,00 à 117,99, « 117,7 » 117,70 à 117,79
		$amountMin = NULL;
		$amountMax = NULL;

		// Un nombre trop grand pour un flottant devient INF, qu'aucun montant ne vaut et que le SQL lirait comme une colonne
		if(
			preg_match('/^-?([0-9]+)\.?([0-9]{0,2})$/', str_replace([' ', ','], ['', '.'], $search), $match) === 1 and
			is_finite((float)$match[1])
		) {
			$amountMin = (float)($match[1].'.'.str_pad($match[2], 2, '0'));
			$amountMax = (float)($match[1].'.'.str_pad($match[2], 2, '9'));
		}

		$date = NULL;

		if(preg_match('/^([0-9]{1,2})\/([0-9]{1,2})(\/([0-9]{4}))?$/', $search, $match) === 1) {

			$day = (int)$match[1];
			$month = (int)$match[2];
			$year = isset($match[4]) ? (int)$match[4] : NULL;

			// Une année absente admet le 29 février, d'où l'année bissextile prise pour le contrôle.
			if(checkdate($month, $day, $year ?? 2000)) {
				$date = ($year === NULL ? '%' : $year).sprintf('-%02d-%02d', $month, $day);
			}

		}

		// Le mois de dépôt et celui du document arrivent d'une adresse : seul un mois du calendrier filtre, qu'un
		// justificatif y soit ou non
		$isMonth = fn(?string $month) => (
			$month !== NULL and
			preg_match('/^([0-9]{4})-([0-9]{2})$/', $month, $match) === 1 and
			checkdate((int)$match[2], 1, (int)$match[1])
		);

		if($isMonth($deposit) === FALSE) {
			$deposit = NULL;
		}

		if($isMonth($document) === FALSE) {
			$document = NULL;
		}

		return new \Search([
			'text' => $search,
			'amountMin' => $amountMin,
			'amountMax' => $amountMax,
			'date' => $date,
			'nature' => $nature,
			'deposit' => $deposit,
			'document' => $document,
		], $sort)->validateSort(self::SORTS, Proof::getSortDefault($tab));

	}

	/**
	 * La condition qu'un montant tapé pose sur `$column`, une colonne ou une expression SQL, dans les deux
	 * signes, ou NULL quand la recherche n'est pas un montant. Toutes les recherches des justificatifs et
	 * de leurs candidats la partagent, pour qu'un même montant tapé trouve la même chose partout.
	 */
	public static function getAmountSearchSql(string $column, \Search $search): ?string {

		if($search->get('amountMin') === NULL) {
			return NULL;
		}

		return 'ABS('.$column.') BETWEEN '.sprintf('%.2F', $search->get('amountMin')).' AND '.sprintf('%.2F', $search->get('amountMax'));

	}

	/**
	 * Rattache en une fois les lignes cochées (B), qu'elles partent d'un justificatif vers des lignes
	 * ou d'une ligne vers des justificatifs : chaque lien porte son justificatif et sa cible, déjà
	 * construits. Depuis une ligne, les rattachements décochés se détachent dans la même transaction.
	 * Tout passe ou rien : un justificatif qui n'est plus actif refuse le geste par le message de
	 * `acceptAttach()`, que l'appelant lit par son `FailWatch`, et rien n'est écrit.
	 */
	public static function attach(\Collection $cProofCashflow, \Collection $cProofCash, \Collection $cProofOperation, \Collection $cProofCashflowDetach = new \Collection(), \Collection $cProofCashDetach = new \Collection(), \Collection $cProofOperationDetach = new \Collection()): void {

		Proof::model()->beginTransaction();

			// Le règlement d'une vente suit la commission qu'un justificatif d'achat dit retenue sur le
			// virement : il est accordé ou refusé avant qu'aucun lien ne s'écrive
			if(
				self::lockForAttach($cProofCashflow, $cProofCash, $cProofOperation) === FALSE or
				CashflowLib::lockDeleteWritten($cProofCashflowDetach) === FALSE or
				CashflowLib::synchronizeCommission($cProofCashflow, $cProofCashflowDetach) === FALSE
			) {

				Proof::model()->commit();

				return;

			}

			foreach($cProofCashflowDetach as $eProofCashflow) {
				CashflowLib::delete($eProofCashflow, synchronizeCommission: FALSE);
			}

			foreach($cProofCashDetach as $eProofCash) {
				CashLib::delete($eProofCash);
			}

			foreach($cProofOperationDetach as $eProofOperation) {
				OperationLib::delete($eProofOperation);
			}

			foreach($cProofCashflow as $eProofCashflow) {
				CashflowLib::create($eProofCashflow);
			}

			foreach($cProofCash as $eProofCash) {
				CashLib::create($eProofCash);
			}

			foreach($cProofOperation as $eProofOperation) {
				OperationLib::create($eProofOperation);
			}

		Proof::model()->commit();

	}

	/**
	 * Relit sous verrou, dans la transaction de attach(), les justificatifs des liens à créer. Leur
	 * statut a été lu avant elle (`acceptAttach()`, au `build()` du lien) : une mise à la corbeille
	 * validée entre-temps laisserait un justificatif rapproché à la corbeille, qu'aucun écran ne montre
	 * plus. Le verrou est celui que prend delete(), qui recompte ensuite les rattachements.
	 *
	 * Rend FALSE après avoir refusé chaque sorte de lien dont un justificatif n'est plus actif.
	 */
	private static function lockForAttach(\Collection $cProofCashflow, \Collection $cProofCash, \Collection $cProofOperation): bool {

		$proofs = array_values(array_unique(array_merge(
			$cProofCashflow->getColumnCollection('proof')->getIds(),
			$cProofCash->getColumnCollection('proof')->getIds(),
			$cProofOperation->getColumnCollection('proof')->getIds()
		)));

		if($proofs === []) {
			return TRUE;
		}

		$cProofLocked = Proof::model()
			->select(['id', 'status'])
			->whereId('IN', $proofs)
			->option('for-update')
			->getCollection(NULL, NULL, 'id');

		$isRefused = fn(Cashflow|Cash|Operation $eLink): bool => (
			$cProofLocked->offsetExists($eLink['proof']['id']) === FALSE or
			$cProofLocked[$eLink['proof']['id']]['status'] !== Proof::ACTIVE
		);

		$accepted = TRUE;

		if($cProofCashflow->find($isRefused)->notEmpty()) {
			Cashflow::fail('proof.attach');
			$accepted = FALSE;
		}

		if($cProofCash->find($isRefused)->notEmpty()) {
			Cash::fail('proof.attach');
			$accepted = FALSE;
		}

		if($cProofOperation->find($isRefused)->notEmpty()) {
			Operation::fail('proof.attach');
			$accepted = FALSE;
		}

		return $accepted;

	}

	/** La date de la suppression définitive, NULL hors de la corbeille et pour un justificatif conservé, que la purge ne prend jamais. */
	public static function fillPurgeDates(\Collection $cProof): void {

		foreach($cProof as $eProof) {

			$eProof->expects(['documented', 'status', 'deletedAt']);

			// Un justificatif cité peut se trouver à la corbeille, bien qu'il ne puisse plus y aller : mis à la
			// corbeille avant que la pièce retienne un justificatif, ou cité ensuite par une écriture qui prend
			// son numéro en pièce (`getDocumentedFinancialYearSql()`). La purge l'épargne, et les écrans le disent
			// au lieu d'annoncer une date
			$eProof['purgeDate'] = match($eProof['status']) {
				Proof::DELETED => $eProof['documented'] ? NULL : date('Y-m-d', strtotime('+'.(ProofSetting::TRASH_DAYS + 1).' day', strtotime(substr($eProof['deletedAt'], 0, 10)))),
				Proof::ACTIVE => NULL,
			};

		}

	}

	/**
	 * Pose `documented` sur chaque justificatif : vrai quand une écriture de l'exercice de sa date ou du
	 * suivant, ou une dette de la clôture de l'exercice précédent, porte sa pièce, telle que
	 * `Proof::getDocument()` l'écrit (`getDocumentedFinancialYearSql()`). La pièce décide, quel que soit le
	 * tiers : deux justificatifs qui donnent la même pièce se conservent tous deux, une pièce perdue ne se
	 * rattrapant pas. La comparaison se fait en base, par la collation de la colonne, que PHP ne
	 * reproduirait pas (casse, accents, espaces finales), d'où une colonne par justificatif et non une liste
	 * de pièces relue en PHP.
	 *
	 * Une limite, acceptée le 21/10/2026 : une écriture créée depuis un justificatif sans numéro
	 * a une pièce vide (`Proof::getNumberDocument()`), et ce justificatif n'est alors gardé que par son
	 * rattachement. Détaché, il va à la corbeille, mais l'écriture se voit : sans pièce ni justificatif,
	 * `\journal\OperationLib::getMissingDocumentSql()` la compte et la clôture se refuse (R-134).
	 *
	 * Un doublon ne compte pas l'écriture que son jumeau actif retient déjà par sa propre pièce et ses propres
	 * exercices (décidé le 2026-12-13) : la pièce reste conservée par le jumeau, que cette écriture retient, et
	 * le doublon peut aller à la corbeille. Le jumeau à la corbeille, ou retiré du doublon, ne le couvre plus.
	 * Détaché de l'écriture, le jumeau la couvre encore : sa pièce le retient toujours.
	 * `$forUpdate` relit les jumeaux sous verrou (`lockForDelete()`, qui les verrouille avant le doublon) : une
	 * corbeille du jumeau en même temps attend, ou se voit.
	 */
	public static function fillDocumented(\Collection $cProof, bool $forUpdate = FALSE): void {

		if($cProof->empty()) {
			return;
		}

		$cProofTwin = self::getDocumentedTwins($cProof, $forUpdate);

		$documents = [];
		$select = [];

		foreach($cProof as $eProof) {

			$eProof->expects(['date']);

			$documents[$eProof['id']] = $eProof->getDocument();

			$condition = 'm1.document = '.\journal\Operation::model()->format($documents[$eProof['id']]).' AND ('.self::getDocumentedFinancialYearSql($eProof).')';

			if($cProofTwin->offsetExists($eProof['id'])) {

				$eProofTwin = $cProofTwin[$eProof['id']];

				// Une comparaison à NULL ne couvre pas l'écriture : sans COALESCE, NOT NULL effacerait la ligne du MAX
				$condition .= ' AND NOT COALESCE(m1.document = '.\journal\Operation::model()->format($eProofTwin->getDocument()).' AND ('.self::getDocumentedFinancialYearSql($eProofTwin).'), 0)';

			}

			$select['proof'.$eProof['id']] = new \Sql('COALESCE(MAX('.$condition.'), 0)', 'bool');

		}

		$eOperation = new \journal\OperationModel()
			->select($select)
			->whereDocument('IN', array_values(array_unique($documents)))
			->get();

		foreach($cProof as $eProof) {
			$eProof['documented'] = $eOperation['proof'.$eProof['id']];
		}

	}

	/**
	 * Les jumeaux actifs des doublons de `$cProof`, indexés par le doublon, avec ce que leur pièce et leurs
	 * exercices demandent. `duplicateOf` se relit en base : les sélections qui appellent `fillDocumented()` ne le
	 * portent pas toutes.
	 */
	private static function getDocumentedTwins(\Collection $cProof, bool $forUpdate): \Collection {

		// `option()` ne lit pas de `if:` : l'option posée verrouille, quelle que soit sa valeur
		$lock = fn(ProofModel $mProof): ProofModel => $forUpdate ? $mProof->option('for-update') : $mProof;

		$cProofDuplicate = $lock(Proof::model()
			->select(['id', 'duplicateOf'])
			->whereId('IN', $cProof->getIds())
			->whereDuplicateOf('!=', NULL))
			->getCollection();

		if($cProofDuplicate->empty()) {
			return new \Collection();
		}

		$cProofActive = $lock(Proof::model()
			->select(['id', 'number', 'date', 'fileName'])
			->whereId('IN', $cProofDuplicate->getColumnCollection('duplicateOf')->getIds())
			->whereStatus(Proof::ACTIVE))
			->getCollection(index: 'id');

		$cProofTwin = new \Collection();

		foreach($cProofDuplicate as $eProofDuplicate) {
			if($cProofActive->offsetExists($eProofDuplicate['duplicateOf']['id'])) {
				$cProofTwin[$eProofDuplicate['id']] = $cProofActive[$eProofDuplicate['duplicateOf']['id']];
			}
		}

		return $cProofTwin;

	}

	/**
	 * Les exercices dont les écritures montrent et retiennent un justificatif par sa pièce (décidé le
	 * 2026-12-13) : celui qui contient sa date, et le suivant quand il existe, où le produit écrit lui-même
	 * une pièce d'un exercice clos (`WritingLib::getFinancialYearForJournal()`) et où passe le paiement d'une
	 * facture de fin d'exercice. Jamais un exercice antérieur, hors des dettes de sa clôture
	 * (`getDocumentedFinancialYearSql()`) : les pièces se renumérotent d'un exercice à l'autre. Aucun, et
	 * alors toutes les écritures comptent, pour un justificatif sans date, qui n'a pas été lu, et pour une
	 * date qu'aucun exercice ne contient, comme celle d'une pièce de la veille du premier exercice : un
	 * justificatif détruit sous une écriture qui le cite ne se rattrape pas.
	 */
	public static function getDocumentFinancialYears(Proof $eProof): \Collection {

		$eProof->expects(['date']);

		$eFinancialYear = self::getFinancialYear($eProof['date']);

		if($eFinancialYear->empty()) {
			return new \Collection();
		}

		// Par getAll(), lue une fois par structure, et non par `FinancialYearLib::getNextFinancialYear()`, qui
		// ferait une requête par justificatif d'une liste
		$eFinancialYearNext = \financialYear\FinancialYearLib::getAll()
			->find(fn(\financialYear\FinancialYear $e) => $e['startDate'] > $eFinancialYear['endDate'])
			->sort(['startDate' => SORT_ASC])
			->first() ?? new \financialYear\FinancialYear();

		$cFinancialYear = new \Collection([$eFinancialYear['id'] => $eFinancialYear]);

		if($eFinancialYearNext->notEmpty()) {
			$cFinancialYear[$eFinancialYearNext['id']] = $eFinancialYearNext;
		}

		return $cFinancialYear;

	}

	/**
	 * La borne de `getDocumentFinancialYears()` en SQL sur `m1`, une écriture, plus une exception : dans
	 * l'exercice qui précède celui de la date, les factures non parvenues et à établir de sa clôture
	 * (`JournalSetting::HASH_LETTER_ACCRUAL`, dernière lettre du hash) citent en pièce une facture datée de
	 * l'exercice suivant (`financialYear\ClosingAccrualLib`), et la retiennent (décidé le 2026-12-13). Le
	 * hash les marque, pas leur date : une autre écriture du dernier jour de l'exercice précédent ne compte pas.
	 * Une dette de clôture reprise d'un FEC porte la lettre de l'import, et n'est pas reconnue.
	 */
	private static function getDocumentedFinancialYearSql(Proof $eProof): string {

		$cFinancialYear = self::getDocumentFinancialYears($eProof);

		if($cFinancialYear->empty()) {
			return '1';
		}

		$eFinancialYear = $cFinancialYear->first();

		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getAll()
			->find(fn(\financialYear\FinancialYear $e) => $e['endDate'] < $eFinancialYear['startDate'])
			->sort(['startDate' => SORT_DESC])
			->first() ?? new \financialYear\FinancialYear();

		$sql = 'm1.financialYear IN ('.implode(', ', $cFinancialYear->getIds()).')';

		if($eFinancialYearPrevious->notEmpty()) {
			$sql .= ' OR (m1.financialYear = '.$eFinancialYearPrevious['id'].' AND m1.hash LIKE '.\journal\Operation::model()->format('%'.\journal\JournalSetting::HASH_LETTER_ACCRUAL).')';
		}

		return $sql;

	}

	/**
	 * Pose sur chaque justificatif ses rattachements, `cProofCashflow`, `cProofCash` et
	 * `cProofOperation`, en trois requêtes pour toute la collection, avec leur nombre (`linked`) et
	 * le total de leurs opérations bancaires et lignes de caisse (`amountLinked`, NULL tant qu'il n'en
	 * additionne pas au moins deux). Un rattachement à des écritures porte le résumé de son groupe dans
	 * `eOperation`, et chaque rattachement l'exercice de sa cible dans `eFinancialYear`, qui dit
	 * pourquoi il ne se détache plus (R-23).
	 */
	public static function fillLinks(\Collection $cProof): void {

		if($cProof->empty()) {
			return;
		}

		$proofIds = $cProof->getIds();

		$ccProofCashflow = Cashflow::model()
			->select([
				'id', 'proof',
				'cashflow' => Cashflow::getSelection()['cashflow']
			] + Cashflow::getWrittenSelection())
			->whereProof('IN', $proofIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

		$ccProofCash = Cash::model()
			->select([
				'id', 'proof',
				'cash' => Cash::getSelection()['cash']
			])
			->whereProof('IN', $proofIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

		$ccProofOperation = Operation::model()
			->select([
				'id', 'hash',
				'proof' => ['number', 'fileName'],
				'date' => Operation::getSelection()['date']
			])
			->whereProof('IN', $proofIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

		$ccProofAsset = Asset::model()
			->select([
				'id', 'proof',
				'asset' => ['description']
			])
			->whereProof('IN', $proofIds)
			->sort(['id' => SORT_ASC])
			->getCollection(index: ['proof', 'id']);

		$hashes = [];

		foreach($ccProofOperation as $cProofOperation) {
			foreach($cProofOperation as $eProofOperation) {
				$hashes[] = $eProofOperation['hash'];
			}
		}

		$cOperation = OperationLib::getGroupsByHash($hashes);
		$descriptions = OperationLib::getDescriptionsByDocument($hashes);

		foreach($ccProofCashflow as $cProofCashflow) {
			foreach($cProofCashflow as $eProofCashflow) {
				$eProofCashflow['eFinancialYear'] = self::getFinancialYear($eProofCashflow['cashflow']['date']);
			}
		}

		foreach($ccProofCash as $cProofCash) {
			foreach($cProofCash as $eProofCash) {
				$eProofCash['eFinancialYear'] = self::getFinancialYear($eProofCash['cash']['date']);
			}
		}

		// Un lien n'existe que tant que son groupe existe : la suppression du groupe passe par
		// `\journal\OperationLib::replaceAccountingHash()`, qui emporte le lien.
		foreach($ccProofOperation as $cProofOperation) {
			foreach($cProofOperation as $eProofOperation) {
				$eProofOperation['eOperation'] = $cOperation[$eProofOperation['hash']];
				// Le libellé du groupe quand aucune de ses lignes ne porte la pièce du justificatif, rattaché à la main
				$eProofOperation['description'] = $descriptions[$eProofOperation['hash']][$eProofOperation['proof']->getDocument()] ?? $eProofOperation['eOperation']['description'];
				$eProofOperation['eFinancialYear'] = self::getFinancialYear($eProofOperation['eOperation']['date']);
			}
		}

		foreach($cProof as $eProof) {

			$eProof['cProofCashflow'] = $ccProofCashflow->offsetExists($eProof['id']) ? $ccProofCashflow[$eProof['id']] : new \Collection();
			$eProof['cProofCash'] = $ccProofCash->offsetExists($eProof['id']) ? $ccProofCash[$eProof['id']] : new \Collection();
			$eProof['cProofOperation'] = $ccProofOperation->offsetExists($eProof['id']) ? $ccProofOperation[$eProof['id']] : new \Collection();
			$eProof['cProofAsset'] = $ccProofAsset->offsetExists($eProof['id']) ? $ccProofAsset[$eProof['id']] : new \Collection();

			// Un document d'immobilisation compte comme un rattachement, sans rien justifier : il range le
			// justificatif dans « Rattachés », la couverture reste celle des écritures (décision du 2026-10-15).
			$eProof['linked'] = $eProof['cProofCashflow']->count() + $eProof['cProofCash']->count() + $eProof['cProofOperation']->count() + $eProof['cProofAsset']->count();

			// Les montants gardent leur signe, comme sur l'opération : un avoir remboursé compte en positif.
			// Un groupe d'écritures n'en a pas, son montant est celui de ses débits : il ne s'additionne
			// donc pas, et le total est celui des seules opérations et lignes de caisse (« Total hors
			// écritures », décidé le 2026-10-05). Sur une seule ligne, il répéterait son montant sans
			// rien apprendre (décision du 2026-10-05).
			if($eProof['cProofCashflow']->count() + $eProof['cProofCash']->count() < 2) {
				$eProof['amountLinked'] = NULL;
			} else {
				$eProof['amountLinked'] = round(
					$eProof['cProofCashflow']->sum(fn($eProofCashflow) => $eProofCashflow['cashflow']['amount']) +
					$eProof['cProofCash']->sum(fn($eProofCash) => $eProofCash['cash']->getSignedAmountIncludingVat()),
					2
				);
			}

		}

	}

	/**
	 * Les écritures que le justificatif atteint, une par groupe d'écritures, sous `cOperationGroup`, chacune
	 * avec les rattachements qui y mènent : une opération bancaire par ses écritures, une ligne de caisse
	 * par la sienne, ou le groupe rattaché directement. Ce qui ne mène encore à aucune écriture reste à part,
	 * sous `cProofCashflowPending` et `cProofCashPending`. Attend `fillLinks()`, dont les autres appelants
	 * n'ont pas à payer cette lecture.
	 */
	public static function fillOperationGroups(Proof $eProof): void {

		$eProof->expects(['cProofCashflow', 'cProofCash', 'cProofOperation']);

		$hashesByCashflow = [];

		if($eProof['cProofCashflow']->notEmpty()) {

			$cOperationCashflow = \journal\OperationCashflow::model()
				->select(['cashflow', 'hash'])
				->whereCashflow('IN', $eProof['cProofCashflow']->getColumnCollection('cashflow')->getIds())
				->whereHash('!=', NULL)
				->getCollection();

			foreach($cOperationCashflow as $eOperationCashflow) {
				$hashesByCashflow[$eOperationCashflow['cashflow']['id']][$eOperationCashflow['hash']] = $eOperationCashflow['hash'];
			}

		}

		$hashes = array_merge(
			$eProof['cProofOperation']->getColumn('hash'),
			array_filter($eProof['cProofCash']->getColumnCollection('cash')->getColumn('accountingHash')),
			...array_map(array_values(...), array_values($hashesByCashflow)),
		);

		$cOperationGroup = OperationLib::getGroupsByHash(array_values(array_unique($hashes)), accounts: TRUE);

		foreach($cOperationGroup as $eOperationGroup) {
			$eOperationGroup['eFinancialYear'] = self::getFinancialYear($eOperationGroup['date']);
			$eOperationGroup['cProofCashflow'] = new \Collection();
			$eOperationGroup['cProofCash'] = new \Collection();
			$eOperationGroup['cProofOperation'] = new \Collection();
		}

		// Un rattachement dont aucune écriture n'existe plus attend l'import comme celui qui n'en a jamais eu
		$eProof['cProofCashflowPending'] = new \Collection();
		$eProof['cProofCashPending'] = new \Collection();

		foreach($eProof['cProofCashflow'] as $eProofCashflow) {

			$cOperationGroupReached = $cOperationGroup->find(fn($eOperationGroup) => isset($hashesByCashflow[$eProofCashflow['cashflow']['id']][$eOperationGroup['hash']]), clone: FALSE);

			if($cOperationGroupReached->empty()) {
				$eProof['cProofCashflowPending'][$eProofCashflow['id']] = $eProofCashflow;
			}

			foreach($cOperationGroupReached as $eOperationGroup) {
				$eOperationGroup['cProofCashflow'][$eProofCashflow['id']] = $eProofCashflow;
			}

		}

		foreach($eProof['cProofCash'] as $eProofCash) {

			$hash = $eProofCash['cash']['accountingHash'];

			if($hash === NULL or $cOperationGroup->offsetExists($hash) === FALSE) {
				$eProof['cProofCashPending'][$eProofCash['id']] = $eProofCash;
			} else {
				$cOperationGroup[$hash]['cProofCash'][$eProofCash['id']] = $eProofCash;
			}

		}

		foreach($eProof['cProofOperation'] as $eProofOperation) {
			if($cOperationGroup->offsetExists($eProofOperation['hash'])) {
				$cOperationGroup[$eProofOperation['hash']]['cProofOperation'][$eProofOperation['id']] = $eProofOperation;
			}
		}

		$eProof['cOperationGroup'] = $cOperationGroup->sort(['date' => SORT_DESC, 'hash' => SORT_ASC]);

	}

	/**
	 * Les groupes d'écritures qui portent la pièce du justificatif sans qu'aucun de ses rattachements y
	 * mène, sous `cOperationDocumented`, résumés comme `cOperationGroup` : ce qui le retient
	 * (`fillDocumented()`), corbeille comprise, où un doublon n'a plus de jumeau et redevient retenu par
	 * l'écriture créée depuis celui-ci. La pièce se compare en base, pour la même raison que dans `fillDocumented()`, et dans les mêmes
	 * exercices (`getDocumentedFinancialYearSql()`). Seule la fiche
	 * les montre (le 2026-11-30), sur la forme d'un groupe de `cOperationGroup` qu'aucun rattachement
	 * n'atteint. Attend `fillDocumented()` et `fillOperationGroups()`.
	 */
	public static function fillOperationsDocumented(Proof $eProof): void {

		$eProof->expects(['documented', 'cOperationGroup']);

		$eProof['cOperationDocumented'] = new \Collection();

		if($eProof['documented'] === FALSE) {
			return;
		}

		$hashes = \journal\Operation::model()
			->select(['hash'])
			->whereDocument($eProof->getDocument())
			->where(self::getDocumentedFinancialYearSql($eProof))
			->whereHash('NOT IN', $eProof['cOperationGroup']->getKeys(), if: $eProof['cOperationGroup']->notEmpty())
			->group(new \Sql('m1.hash'))
			->getColumn('hash');

		$cOperationGroup = OperationLib::getGroupsByHash($hashes, accounts: TRUE);
		$descriptions = OperationLib::getDescriptionsByDocument($hashes);

		foreach($cOperationGroup as $hash => $eOperationGroup) {

			$eOperationGroup['eFinancialYear'] = self::getFinancialYear($eOperationGroup['date']);
			$eOperationGroup['cProofCashflow'] = new \Collection();
			$eOperationGroup['cProofCash'] = new \Collection();
			$eOperationGroup['cProofOperation'] = new \Collection();

			// Un groupe de clôture porte plusieurs pièces : le justificatif le nomme par sa ligne, comme ses
			// rattachements (`fillLinks()`). Le repli sert la pièce que la base tient pour égale sous sa
			// collation sans l'être octet pour octet.
			$eOperationGroup['description'] = $descriptions[$hash][$eProof->getDocument()] ?? $eOperationGroup['description'];

		}

		$eProof['cOperationDocumented'] = $cOperationGroup->sort(['date' => SORT_DESC, 'hash' => SORT_ASC]);

	}

	public static function getVat(Proof $eProof): float {

		$eProof->expects(['vatByRate']);

		return round(array_sum(array_column($eProof['vatByRate'] ?? [], 'amount')), 2);

	}

	public static function fillVatRequired(\Collection $cProof): void {

		if($cProof->empty()) {
			return;
		}

		$dates = [];

		foreach($cProof as $eProof) {
			$dates[$eProof['id']] = self::getVatDate($eProof);
		}

		$hasVat = \structure\ConfigurationLib::getHasVatByDates(\structure\Structure::getConnected(), array_values(array_unique($dates)));

		foreach($cProof as $eProof) {
			$eProof['isVatRequired'] = $hasVat[$dates[$eProof['id']]];
		}

	}

	private static function getVatDate(Proof $eProof): string {

		$eProofCashflow = $eProof['cProofCashflow']->find(fn($eProofCashflow) => $eProofCashflow['eFinancialYear']->notEmpty(), limit: 1, default: new Cashflow());

		if($eProofCashflow->notEmpty()) {
			return $eProofCashflow['cashflow']['date'];
		}

		$eProofCash = $eProof['cProofCash']->find(fn($eProofCash) => $eProofCash['eFinancialYear']->notEmpty(), limit: 1, default: new Cash());

		if($eProofCash->notEmpty()) {
			return $eProofCash['cash']['date'];
		}

		$eProofOperation = $eProof['cProofOperation']->find(fn($eProofOperation) => $eProofOperation['eFinancialYear']->notEmpty(), limit: 1, default: new Operation());

		if($eProofOperation->notEmpty()) {
			return $eProofOperation['eOperation']['date'];
		}

		return $eProof->getDate();

	}

	public static function fillFiles(\Collection $cProof): void {

		if($cProof->empty()) {
			return;
		}

		$ccFile = FileLib::getByProofs($cProof->getIds());

		foreach($cProof as $eProof) {

			$eProof['cFile'] = $ccFile->offsetExists($eProof['id']) ? $ccFile[$eProof['id']] : new \Collection();

			foreach($eProof['cFile'] as $eFile) {
				$eFile['proof'] = $eProof;
			}

		}

	}

	/**
	 * Un exercice clos fige ce qui s'y rattache (R-23). Une date sans exercice n'a rien de figé.
	 */
	public static function isClosedDate(?string $date): bool {

		$eFinancialYear = self::getFinancialYear($date);

		return (
			$eFinancialYear->notEmpty() and
			$eFinancialYear->isClosed()
		);

	}

	/**
	 * L'exercice qui contient une date, lu parmi tous ceux de la structure : `getAll()` est mémoïsé,
	 * si bien qu'une liste de rattachements ne coûte pas une requête par ligne.
	 */
	public static function getFinancialYear(?string $date): \financialYear\FinancialYear {

		if($date === NULL) {
			return new \financialYear\FinancialYear();
		}

		return \financialYear\FinancialYearLib::getAll()
			->find(fn($eFinancialYear) => ($eFinancialYear['startDate'] <= $date and $date <= $eFinancialYear['endDate']))
			->first() ?? new \financialYear\FinancialYear();

	}

	/**
	 * Le fichier envoyé et le nom posté, construits ensemble : leurs refus vont au `FailWatch` de
	 * l'appelant, et rien ne s'écrit. Chaque classe a sa liste, qui reprend ses propres descriptions.
	 * `$wrapper` range tous les refus sous un même champ, celui d'un formulaire qui porte le fichier
	 * parmi d'autres champs.
	 */
	public static function buildDeposit(Proof $e, ?string $content, array $input, ?string $origin = NULL, ?\Closure $wrapper = NULL): File {

		$lFile = new \PropertyList('create', $origin);
		$lProof = new \PropertyList('create', $origin);

		if($wrapper !== NULL) {
			$lFile->setWrapper($wrapper);
			$lProof->setWrapper($wrapper);
		}

		$eFile = new File();
		$eFile->build(['content'], ['content' => $content], $lFile);

		$e->build(self::getPropertiesCreate($origin), $input, $lProof);

		return $eFile;

	}

	/**
	 * Un dépôt part à la lecture, sauf depuis le panneau de rattachement, quelle que soit la cible (IM-2,
	 * étendu à toutes les cibles le 2026-11-15) : le justificatif y est rattaché à la main à une ligne qui
	 * existe déjà.
	 */
	public static function isReadAtDeposit(bool $attach): bool {
		return ($attach === FALSE);
	}

	/**
	 * Le dépôt depuis l'écran : le fichier envoyé et le nom posté se construisent ensemble, pour que
	 * le refus de l'un et de l'autre se disent sous le même `FailWatch`, puis le justificatif se crée.
	 * Le fichier arrive par `$_FILES`, que la page lit (`FileLib::getUploaded()`).
	 *
	 * `$origin` vaut `deposit` pour « Mes justificatifs » : ni dossier (R-32), ni fichier effacé rendu.
	 * Il vaut `api` pour un dépôt par clé : un fichier déjà déposé ne se refuse pas, `$e` devient le
	 * justificatif qui le porte, sans rien écrire, et `found` le dit à la route, qui répond 200. Le
	 * fichier effacé d'un justificatif de membre est retrouvé de même et ne lui est pas rendu : une clé
	 * n'écrit jamais sur le justificatif d'un membre (décidé le 2026-11-03).
	 *
	 * @return string Le nom déposé, que l'écran de dépôt garde à sa ligne : la création le convertit
	 * (`convertName()`), ou le remplace par celui du justificatif rendu.
	 */
	public static function createDeposit(Proof $e, ?string $content, array $input, ?string $origin = NULL, int $readDelay = 0, bool $read = TRUE, bool $purchase = FALSE): string {

		$fw = new \FailWatch();

		$eFile = self::buildDeposit($e, $content, $input, $origin);

		$fw->validate();

		$e['found'] = FALSE;

		if($origin === 'api') {

			$eFileExisting = FileLib::getByContent($eFile['content']);

			if($eFileExisting->notEmpty()) {

				$eProofExisting = self::getById($eFileExisting['proof']['id'], Proof::getSelection());

				if(
					$eFileExisting['hash'] !== NULL or
					$eProofExisting->isDepositedByApi() === FALSE
				) {

					$e->merge($eProofExisting);
					$e['found'] = TRUE;

					return $e['fileName'];

				}

			}

		}

		$name = $e['fileName'];

		self::create($e, $eFile, $readDelay, read: $read, purchase: $purchase);

		return $name;

	}

	/**
	 * Dépose un justificatif avec son fichier 1. `$eFile` est construit par l'appelant, dont
	 * `build()` a déjà reconnu le type, borné la taille et écarté le doublon.
	 *
	 * Le seul doublon que `build()` laisse passer est le fichier d'un justificatif effacé : il est rendu
	 * à sa ligne (CL-25, décidé le 2026-10-04), et `$e` devient ce justificatif, qui garde son nom et ses
	 * rattachements. `givenBack` le dit à l'écran de dépôt, qui l'annonce « Fichier rendu ».
	 *
	 * `$purchase` : déposé depuis la vue « Achats », un justificatif neuf porte le sens d'achat (AC-4) ;
	 * un justificatif retrouvé garde le sien.
	 *
	 * `$eEmail` : l'e-mail reçu à l'adresse de dépôt qui l'apporte (E-6), comme `$purchase` sans effet sur
	 * un justificatif retrouvé, qui garde son origine.
	 */
	public static function create(Proof $e, File $eFile = new File(), int $readDelay = 0, bool $read = TRUE, bool $purchase = FALSE, Email $eEmail = new Email(), bool $generated = FALSE): void {

		$e->expects(['fileName']);

		// Aucun dépôt ne dit qui a payé : la saisie des écritures le demande
		$e->add(['payer' => NULL]);

		// Un justificatif neuf n'a jamais été lu, ce que `ReadLib::push()` lit pour savoir s'il peut le fermer
		$e->add(['reading' => NULL]);

		$eFile['proof'] = $e;

		FileLib::prepare($eFile);

		$eFileErased = FileLib::getByContent($eFile['content']);

		if(
			$eFileErased->notEmpty() and
			$eFileErased['hash'] === NULL
		) {

			FileLib::giveBack($eFileErased, $eFile);

			// Le justificatif retrouvé garde son dossier et son sens, même déposé depuis « Achats » : les
			// changer réécrirait sans le dire ce que la lecture ou l'utilisateur a posé avant (AC-4)
			$e->merge(self::getById($eFileErased['proof']['id'], Proof::getSelection()));

			$e['givenBack'] = TRUE;

			return;

		}

		$e['givenBack'] = FALSE;

		$e->add(['folder' => NULL, 'customFolder' => new Folder(), 'edited' => new \Set()]);

		$e['email'] = $eEmail;

		// « Achats » est une vue et non un dossier : on n'y range rien (AC-2)
		if($purchase) {
			$e['folder'] = NULL;
			$e['customFolder'] = new Folder();
			self::setPurchase($e);
		}

		// Rangé dans un dossier, il n'est pas lu : un contrat n'a ni montant ni TVA à relever (DO-5)
		$read = (
			$read and
			$e['folder'] === NULL
		);

		$e['type'] = $eFile['type'];

		self::convertName($e);

		$e['size'] = $eFile['size'];
		$e['files'] = 1;
		$e['status'] = Proof::ACTIVE;
		$e['retentionDate'] = \Clock::date();
		$e['expiresAt'] = self::getExpiresAt(\structure\Structure::getConnected(), $e['retentionDate']);

		// Un document que Ouvretaferme produit lui-même (`$generated`) n'est pas un dépôt et ne se refuse pas, mais le registre l'inscrit comme les autres : il prend une place dans le compte de l'essai. Lu sans verrou : deux dépôts simultanés peuvent passer la borne d'un, ce que l'essai tolère, quand un verrou sur le registre de sécurité arrêterait tous les dépôts de la structure.
		$trialMax = $generated ? NULL : self::getTrialDepositMax(\structure\Structure::getConnected());

		if($trialMax !== NULL) {
			FileLib::deleteUnsaved($eFile);
			throw new \FailAction('proof\Proof::trialMax', ['max' => $trialMax]);
		}

		Proof::model()->beginTransaction();

		try {

			parent::create($e);
			FileLib::createFirst($eFile);

			if($read) {
				ReadLib::push($e, $readDelay);
			}

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_CREATE, $e);

			Proof::model()->commit();

		} catch(\Throwable $exception) {

			Proof::model()->rollBack();
			FileLib::deleteUnsaved($eFile);

			throw $exception;

		}

	}

	/**
	 * Le sens choisi par l'utilisateur, que la lecture ne remplace pas (R-08) : le même bit qu'une correction
	 * à la main, qui fait aussi paraître le justificatif dans « Achats » avant d'être lu (AC-2). Le registre
	 * de l'administration le dit donc « corrigé à la main ».
	 */
	private static function setPurchase(Proof $e): void {

		$e['direction'] = Proof::IN;
		$e['edited']->value(Proof::DIRECTION, TRUE);

	}

	/**
	 * Ce qu'une correction change sur le justificatif, sa valeur d'avant prise avant `build()`, dans le journal des
	 * actions. Le nom et le dossier ne sont pas des corrections de ce que le document porte.
	 */
	public static function logCorrect(Proof $eProofOld, Proof $eProof, array $properties): void {

		$properties = \securing\LogLib::getChangedProperties($eProofOld, $eProof, array_values(array_intersect($properties, ProofSetting::PROPERTIES_CORRECT)));

		// Seuls le versé d'un relevé de versements et le net payé d'un bulletin de paie se corrigent à la main : le
		// reste à régler d'une autre pièce, que la correction du montant ou de la nature vide, n'est pas une
		// correction et ne porte pas ce libellé, même quand la pièce prend l'une de ces natures sans somme postée
		if(
			Proof::hasPaidAmountNature($eProofOld['nature']) === FALSE and
			(Proof::hasPaidAmountNature($eProof['nature']) === FALSE or $eProof['amountDueForPayment'] === NULL)
		) {
			$properties = array_values(array_diff($properties, ['amountDueForPayment']));
		}

		// Les taux relus en base et ceux que `build()` reconstruit n'ont ni le même ordre de clés ni la même base : seuls
		// les couples taux et montant disent si la TVA a changé
		$rates = fn(?array $vatByRate) => ($vatByRate === NULL) ? NULL : array_map(fn(array $rate) => [round((float)$rate['rate'], 2), round((float)$rate['amount'], 2)], array_values($vatByRate));

		if(in_array('vatByRate', $properties, TRUE) and $rates($eProofOld['vatByRate']) === $rates($eProof['vatByRate'])) {
			$properties = array_values(array_diff($properties, ['vatByRate']));
		}

		if($properties !== []) {
			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_CORRECT, ['proof' => $eProof, 'eOld' => $eProofOld, 'properties' => $properties]);
		}

	}

	/**
	 * Ce qui suit la correction d'une propriété depuis la fiche ou la liste, une fois enregistrée : son journal, et
	 * pour le tiers, le SIREN de la pièce qu'il reçoit et les pièces du même nom lu qui le prennent aussi. Le tiers de
	 * « Retenir » (`$retained`) ne reçoit pas de SIREN : il ne vient que du nom lu.
	 */
	public static function completeCorrect(Proof $eProofOld, Proof $eProof, string $property, bool $retained = FALSE): void {

		self::logCorrect($eProofOld, $eProof, ProofSetting::PROPERTIES_CORRECT);

		if($property !== 'thirdParty') {
			return;
		}

		if($retained === FALSE) {
			self::setThirdPartySiren($eProof);
		}

		self::propagateThirdParty($eProof);

	}

	public static function update(Proof $e, array $properties): void {

		// « Enregistrer » sans rien remplir, sur un justificatif qui n'a qu'une valeur vide, ne construit rien
		if($properties === []) {
			return;
		}

		if(in_array('fileName', $properties)) {
			self::convertName($e);
		}

		if(in_array('number', $properties)) {
			$e['numberKey'] = self::getNumberKey($e['number']);
			$properties[] = 'numberKey';
		}

		$properties = array_values(array_unique(array_merge($properties, self::prepareNature($e, $properties))));

		// Un relevé bancaire, lu ou corrigé à la main, part dans les imports de la banque par la file, une fois la
		// nature écrite (`BankStatementLib::send()`)
		if(in_array('nature', $properties) and $e['nature'] === Proof::BANK_STATEMENT) {
			BankStatementLib::push($e);
		}

		$isMatched = (array_intersect($properties, MatchLib::PROPERTIES) !== []);
		// Le dossier ferme aussi les échéances qui restent à un échéancier rattaché (`SuggestionLib::isCandidate()`)
		$isSuggested = (array_intersect($properties, SuggestionLib::PROPERTIES) !== [] or in_array('folder', $properties));
		$isLinked = in_array('invoicing', $properties);

		if($isMatched === FALSE and $isSuggested === FALSE and $isLinked === FALSE) {
			parent::update($e, $properties);
			return;
		}

		Proof::model()->beginTransaction();

			if($isMatched) {

				MatchLib::prepare($e, $properties);

				$properties[] = 'duplicateOf';
				$properties[] = 'invoicing';

			}

			// Le lien à une facture électronique se pose par quatre chemins (`MatchLib::prepare()`,
			// `MatchLib::write()`, `MatchLib::matchRelated()`, `DistinctLib::createByProof()`), qui
			// passent tous ici avec `invoicing` dans les propriétés
			$properties = array_values(array_unique(array_merge($properties, self::prepareNatureByInvoicing($e, $properties))));

			// Un avoir reconnu par sa facture électronique retourne son montant, donc ce qu'il propose
			$isSuggested = ($isSuggested or array_intersect($properties, SuggestionLib::PROPERTIES) !== []);

			// La commission qu'un justificatif rattaché dit retenue sur un virement se lit sur ces propriétés,
			// et le règlement de la vente rapprochée la suit
			[$cCashflowCommission, $commissionsBefore] = (array_intersect($properties, CashflowLib::COMMISSION_PROPERTIES) !== []) ?
				CashflowLib::readCommissionByProof($e) :
				[new \Collection(), []];

			parent::update($e, $properties);

			if(in_array('number', $properties) and $e['number'] !== NULL) {
				WritingLib::updateMissingDocumentByProof($e);
			}

			if($isMatched) {
				MatchLib::matchRelated($e);
			}

			CashflowLib::synchronizeCommissionByProof($cCashflowCommission, $commissionsBefore);

			if($isSuggested) {
				SuggestionLib::matchProof($e);
			}

		Proof::model()->commit();

	}

	/**
	 * Un bulletin de paie se range dans « Paie » à son premier rapprochement, s'il n'est dans aucun dossier
	 * (décidé le 2026-12-12) : jusque-là, il attend son paiement dans « Nouveaux ». L'appelant ne l'appelle
	 * qu'au premier rattachement de sa vie, seul moment où la structure ne peut pas l'avoir déjà sorti de
	 * « Paie », faute d'historique des dossiers. Relu sous verrou : un rangement à la main passé entre la
	 * lecture de la fiche et le rattachement l'emporte.
	 */
	public static function filePayslip(Proof $e): void {

		$eProof = Proof::model()
			->select(['id', 'nature', 'folder', 'customFolder'])
			->whereId($e)
			->getForUpdate();

		if(
			$eProof->empty() or
			$eProof['nature'] !== Proof::PAYSLIP or
			$eProof['folder'] !== NULL or
			$eProof['customFolder']->notEmpty()
		) {
			return;
		}

		$eProof['folder'] = Proof::PAYROLL;

		self::update($eProof, ['folder']);

	}

	/**
	 * Les bulletins de paie actifs rangés dans « Paie » sans rattachement, que la lecture y rangeait avant
	 * leur paiement jusqu'au 12/12 (`migration/2026-12-12-justificatifs-bulletins-nouveaux.md`).
	 */
	public static function getPayslipsFiledUnattached(): \Collection {

		return Proof::model()
			->select(['id', 'folder'])
			->whereStatus(Proof::ACTIVE)
			->whereNature(Proof::PAYSLIP)
			->whereFolder(Proof::PAYROLL)
			->whereCustomFolder(NULL)
			->where(new \Sql('NOT '.self::getAttachedSql(), 'bool'))
			->getCollection();

	}

	/**
	 * Les justificatifs d'un dossier libre qu'on supprime reviennent hors dossier, corbeille comprise
	 * (DL-6). Écriture de masse plutôt qu'`update()` ligne à ligne : un dossier libre est un classement,
	 * qui ne change ni l'état de traitement ni ce qui se propose (DL-4), et rien n'est à recalculer.
	 */
	public static function emptyFolder(Folder $eFolder): void {

		Proof::model()
			->whereCustomFolder($eFolder)
			->update(['customFolder' => NULL]);

	}

	public static function detachThirdParty(\thirdParty\ThirdParty $eThirdParty): void {

		$cProof = Proof::model()
			->select(Proof::getSelection())
			->whereThirdParty($eThirdParty)
			->getCollection();

		foreach($cProof as $eProof) {

			$eProof['thirdParty'] = new \thirdParty\ThirdParty();
			$eProof['edited']->value(Proof::THIRD_PARTY, FALSE);

			self::update($eProof, ['thirdParty', 'edited']);

		}

	}

	/**
	 * Le tiers retenu à la main pour un autre justificatif au même nom lu, proposé sans être posé (D6). Le
	 * SIREN prime sur le nom : un justificatif dont le SIREN est sûr et qui a déjà son tiers ne se voit rien
	 * proposer, ce tiers venant du SIREN ou de rien de moins sûr que le nom. Un tiers d'un autre SIREN
	 * n'est jamais proposé (D4) : ce n'est pas l'émetteur.
	 *
	 * Sans tiers, le seul tiers de la structure qui porte le SIREN sûr est proposé d'abord, comme
	 * « Corriger le justificatif » le propose sous le SIREN (`proof:querySiren`) : un SIREN saisi depuis
	 * la fiche, où aucun champ Tiers n'est à remplir, ne laisse alors pas en créer un second. Puis le
	 * tiers d'un autre justificatif retenu à la main pour ce nom, puis celui dont le nom de personne est le
	 * nom lu (`getThirdPartyByPersonName()`).
	 */
	public static function getThirdPartyRetained(Proof $eProof): \thirdParty\ThirdParty {

		$eProof->expects(['thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'vatNumber', 'thirdParty', 'edited']);

		$siren = $eProof->getSiren();

		if(
			$siren !== NULL and
			$eProof['thirdParty']->empty() and
			MatchLib::isSirenOfStructure($siren, \structure\Structure::getConnected()) === FALSE
		) {

			$cThirdParty = \thirdParty\ThirdPartyLib::getBySiren($siren);

			if($cThirdParty->count() === 1) {
				return $cThirdParty->first();
			}

		}

		if(
			$eProof['thirdPartyName'] === NULL or
			$eProof['edited']->value(Proof::THIRD_PARTY) or
			($siren !== NULL and $eProof['thirdParty']->notEmpty())
		) {
			return self::getThirdPartyByPersonName($eProof, $siren);
		}

		$eProofRetained = Proof::model()
			->select([
				'thirdParty' => ['name', 'siren', 'siret']
			])
			->whereThirdPartyName($eProof['thirdPartyName'])
			->whereStatus(Proof::ACTIVE)
			->whereId('!=', $eProof['id'])
			->whereThirdParty('!=', NULL)
			// Sur une propriété `set`, le cadriciel rend LIKE par un ET bit à bit (`Module::whereBuild()`)
			->whereEdited('LIKE', Proof::THIRD_PARTY)
			->sort(['id' => SORT_DESC])
			->get();

		if(
			$eProofRetained->empty() or
			$eProofRetained['thirdParty']->is($eProof['thirdParty']) or
			($siren !== NULL and $eProofRetained['thirdParty']->getSiren() !== NULL and $eProofRetained['thirdParty']->getSiren() !== $siren)
		) {
			return self::getThirdPartyByPersonName($eProof, $siren);
		}

		return $eProofRetained['thirdParty'];

	}

	/**
	 * Un justificatif sans tiers dont le nom lu, même douteux, est celui d'une personne qu'un seul tiers porte,
	 * mots collés ou inversés, civilité devant (`MatchLib::getByPersonName()`) : la fiche le propose plutôt
	 * que d'inciter à créer un doublon (décidé le 2026-12-12). Comme à la lecture, un SIREN sûr ne laisse
	 * chercher que parmi les tiers sans SIREN (D4).
	 */
	private static function getThirdPartyByPersonName(Proof $eProof, ?string $siren): \thirdParty\ThirdParty {

		if(
			$eProof['thirdParty']->notEmpty() or
			$eProof['edited']->value(Proof::THIRD_PARTY) or
			($eProof['thirdPartyName'] ?? $eProof['thirdPartyNameDoubtful']) === NULL
		) {
			return new \thirdParty\ThirdParty();
		}

		$cThirdParty = ($siren === NULL) ?
			\thirdParty\ThirdPartyLib::getAll(new \Search()) :
			\thirdParty\ThirdPartyLib::getWithoutSiren();

		return MatchLib::getByPersonName($cThirdParty, $eProof['thirdPartyName'] ?? $eProof['thirdPartyNameDoubtful']);

	}

	/**
	 * Le tiers posé à la main sur un justificatif, par « Retenir », sur la fiche ou par « Corriger le
	 * justificatif », se pose aussi sur chaque autre justificatif actif, toutes natures, sans tiers, dont le nom
	 * lu, même douteux, est exactement le même : le choix tranche une lecture que ces justificatifs partagent
	 * (décidé le 2026-12-12). Comme la proposition de « Retenir » (`getThirdPartyRetained()`), un SIREN sûr
	 * autre que celui du tiers l'écarte (D4). Ces justificatifs ne sont pas corrigés à la main, et une relecture
	 * les reprend comme toute reconnaissance ; un tiers retiré à la main ne se repose pas. Le tiers s'écrit par
	 * `update()`, qui relance les propositions comme à la lecture. Rend le nombre de justificatifs complétés.
	 */
	public static function propagateThirdParty(Proof $e): int {

		$eProof = Proof::model()
			->select(['id', 'thirdPartyName', 'thirdPartyNameDoubtful', 'edited', 'thirdParty' => ['siren', 'siret']])
			->whereId($e)
			->get();

		$name = $eProof->empty() ? NULL : ($eProof['thirdPartyName'] ?? $eProof['thirdPartyNameDoubtful']);

		if(
			$name === NULL or
			$eProof['thirdParty']->empty() or
			$eProof['edited']->value(Proof::THIRD_PARTY) === FALSE
		) {
			return 0;
		}

		$sirenThirdParty = $eProof['thirdParty']->getSiren();

		// La comparaison de MySQL ignore la casse et les accents : elle ne fait que présélectionner, l'égalité
		// exacte se juge ensuite en PHP
		$cProofSame = Proof::model()
			->select(Proof::getSelection())
			->whereStatus(Proof::ACTIVE)
			->whereId('!=', $eProof['id'])
			->whereThirdParty(NULL)
			->whereEdited('NOT LIKE', Proof::THIRD_PARTY)
			->where(new \Sql('COALESCE(thirdPartyName, thirdPartyNameDoubtful)'), $name)
			->getCollection()
			->find(fn(Proof $eProofSame) => ($eProofSame['thirdPartyName'] ?? $eProofSame['thirdPartyNameDoubtful']) === $name);

		self::fillLinks($cProofSame);

		$propagated = 0;

		foreach($cProofSame as $eProofSame) {

			$siren = $eProofSame->getSiren();

			// Ce que la fiche refuse de corriger, un exercice clos par exemple, ne se corrige pas d'office
			if(
				($siren !== NULL and $sirenThirdParty !== NULL and $siren !== $sirenThirdParty) or
				$eProofSame->acceptCorrectProperty('thirdParty') === FALSE
			) {
				continue;
			}

			$eProofSame['thirdParty'] = $eProof['thirdParty'];

			self::update($eProofSame, ['thirdParty']);

			$propagated++;

		}

		return $propagated;

	}

	/**
	 * Préremplit la création d'un tiers depuis un justificatif. Le SIREN est celui dont on est sûr, et le
	 * nom, quand aucun n'a été tapé, est celui que l'annuaire des entreprises donne à ce SIREN : un nom lu
	 * sur un en-tête pâle ou un logo est souvent faux. La lecture l'a déjà demandé (`ReadLib::getNameOfficial()`) ;
	 * il se redemande ici pour un annuaire resté muet à la lecture, ou un justificatif lu avant. S'il ne
	 * répond pas, le nom lu reste, et à défaut le nom lu que rien n'a confirmé (décidé le 2026-11-13) :
	 * il ne pose rien, le formulaire le montre à l'utilisateur, qui le corrige avant de créer le tiers.
	 * Aucun nom lu ne fait une raison sociale. `$request` remplace l'appel dans les tests.
	 */
	public static function fillThirdParty(Proof $eProof, \thirdParty\ThirdParty $eThirdParty, ?\Closure $request = NULL): void {

		$eProof->expects(['thirdPartyName', 'thirdPartyNameDoubtful', 'siren', 'vatNumber']);
		$eThirdParty->expects(['name']);

		$siren = $eProof->getSiren();

		$nameOfficial = ($eThirdParty['name'] === NULL and $siren !== NULL) ?
			\structure\StructureLib::getSirenName($siren, $request) :
			NULL;

		if($nameOfficial !== NULL) {
			$eThirdParty['name'] = $nameOfficial;
			$eThirdParty['legalName'] = $nameOfficial;
		} else {
			$eThirdParty['name'] ??= $eProof['thirdPartyName'] ?? $eProof['thirdPartyNameDoubtful'];
		}

		$eThirdParty['siren'] = $siren;
		$eThirdParty['vatNumber'] = $eProof['vatNumber'];

	}

	/**
	 * Le SIREN d'un justificatif se pose sur le tiers que l'utilisateur vient de lui choisir sur la fiche,
	 * quand ce tiers n'en porte aucun : les justificatifs suivants le reconnaîtront par lui. Seul ce geste
	 * l'appelle, ni « Retenir », dont le tiers ne vient que du nom lu, qui peut être celui du client, ni
	 * « Créer le tiers », dont le formulaire porte déjà le SIREN, que l'utilisateur a pu vider (arbitrages
	 * du 06/11). Un tiers qui porte un SIREN ou un SIRET ne change pas, le choix ne vaut alors que pour ce
	 * justificatif. Un SIREN déjà porté par un autre tiers ne se pose pas non plus : deux tiers du même
	 * SIREN ne se départagent que par le nom.
	 */
	public static function setThirdPartySiren(Proof $e): void {

		$e->expects(['thirdParty', 'edited', 'siren', 'vatNumber']);

		$siren = $e->getSiren();

		if(
			$siren === NULL or
			$e['thirdParty']->empty() or
			$e['edited']->value(Proof::THIRD_PARTY) === FALSE
		) {
			return;
		}

		$eThirdParty = \thirdParty\ThirdPartyLib::getById($e['thirdParty']['id'], ['id', 'siren', 'siret']);

		if(
			$eThirdParty->empty() or
			$eThirdParty->getSiren() !== NULL or
			\thirdParty\ThirdPartyLib::getBySiren($siren)->notEmpty()
		) {
			return;
		}

		$fw = new \FailWatch();

		$eThirdParty->build(['siren'], ['siren' => $siren]);

		$fw->validate();

		\thirdParty\ThirdPartyLib::update($eThirdParty, ['siren']);

	}

	public static function getNumberKey(?string $number): ?string {

		if($number === NULL) {
			return NULL;
		}

		$key = strtolower(preg_replace('/[^A-Za-z0-9]+/', '', $number));

		return ($key === '') ? NULL : $key;

	}

	public static function normalizeAmount(?float $amount): ?float {

		if($amount === NULL) {
			return NULL;
		}

		[$min, $max] = Proof::model()->getPropertyRange('amount');

		return ($amount < $min or $amount > $max) ? NULL : round($amount, 2);

	}

	public static function normalizeCurrency(?string $currency): ?string {

		if($currency === NULL) {
			return NULL;
		}

		$currency = strtoupper(trim($currency));

		return (preg_match('/^[A-Z]{3}$/', $currency) === 1) ? $currency : NULL;

	}

	public static function normalizeVatByRate(?array $vatByRate): ?array {

		if($vatByRate === NULL) {
			return NULL;
		}

		foreach($vatByRate as $rate) {

			if(
				$rate['rate'] < 0 or $rate['rate'] > 100 or
				self::normalizeAmount($rate['amount']) === NULL or
				($rate['base'] !== NULL and self::normalizeAmount($rate['base']) === NULL)
			) {
				return NULL;
			}

		}

		return $vatByRate;

	}

	/**
	 * La nature d'un document dont on connaît le type (UNTDID 1001) et le total : un avoir par son type
	 * ou par son total négatif, un émetteur pouvant envoyer un avoir en 380 avec des totaux négatifs
	 * (`Invoicing::isIncomingFlow()`), une facture sinon.
	 */
	public static function getNatureByType(?int $type, ?float $amount): string {

		return (\invoicing\InvoicingLib::isCreditNoteType($type) or ($amount !== NULL and $amount < 0)) ?
			Proof::CREDIT_NOTE :
			Proof::INVOICE;

	}

	/**
	 * Remet au signe de la nature le montant, le reste à régler et chaque montant de TVA, base comprise, qui ne sont pas
	 * corrigés à la main : un avoir est négatif, une facture ou un ticket positifs (R-08c). Rend les
	 * propriétés changées, qui s'ajoutent à l'écriture.
	 *
	 * @return string[]
	 */
	public static function prepareSign(Proof $e): array {

		$e->expects(['nature', 'edited', 'amount', 'amountDueForPayment', 'vatByRate']);

		if($e['nature'] === NULL) {
			return [];
		}

		$sign = Proof::getNatureSign($e['nature']);

		$properties = [];

		if(
			$e['edited']->value(Proof::AMOUNT) === FALSE and
			$e['amount'] !== NULL and
			$e['amount'] * $sign < 0
		) {
			$e['amount'] = -$e['amount'];
			$properties[] = 'amount';
		}

		if(
			$e['edited']->value(Proof::AMOUNT) === FALSE and
			$e['amountDueForPayment'] !== NULL and
			$e['amountDueForPayment'] * $sign < 0
		) {
			$e['amountDueForPayment'] = -$e['amountDueForPayment'];
			$properties[] = 'amountDueForPayment';
		}

		if(
			$e['edited']->value(Proof::VAT) === FALSE and
			$e['vatByRate'] !== NULL
		) {

			$vatByRate = Proof::getVatByRateSigned($e['vatByRate'], $sign);

			if($vatByRate != $e['vatByRate']) {
				$e['vatByRate'] = $vatByRate;
				$properties[] = 'vatByRate';
			}

		}

		return $properties;

	}

	/**
	 * Un montant ou une TVA corrigés à la main dont le signe contredit la nature : la structure a dit
	 * par là ce qu'est le document (R-08c, arbitrage (a)).
	 */
	public static function isSignEdited(Proof $e, string $nature): bool {

		$e->expects(['edited', 'amount', 'vatByRate']);

		$sign = Proof::getNatureSign($nature);

		if(
			$e['edited']->value(Proof::AMOUNT) and
			$e['amount'] !== NULL and
			$e['amount'] * $sign < 0
		) {
			return TRUE;
		}

		if(
			$e['edited']->value(Proof::VAT) and
			$e['vatByRate'] !== NULL
		) {

			foreach($e['vatByRate'] as $rate) {
				if($rate['amount'] * $sign < 0) {
					return TRUE;
				}
			}

		}

		return FALSE;

	}

	/**
	 * Le sens que fixe la nature (`Proof::getNatureDirection()`) l'emporte sur toute écriture qui touche la
	 * nature ou le sens : la lecture, la correction à la main, ou une relecture qui garde la nature corrigée
	 * et réécrit le sens lu.
	 *
	 * @return string[]
	 */
	private static function prepareNature(Proof $e, array $properties): array {

		if(array_intersect(['nature', 'direction'], $properties) === []) {
			return [];
		}

		$direction = Proof::getNatureDirection($e['nature']);

		if($direction === NULL) {
			return [];
		}

		$e['direction'] = $direction;

		return ['direction'];

	}

	/**
	 * La nature que dit la facture électronique rattachée. Elle l'emporte sur la lecture, qui la devine
	 * sur une image, alors que le document électronique dit lui-même ce qu'il est : seule une correction
	 * à la main l'emporte sur elle, celle de la nature ou celle d'un montant au signe contraire. Un lien
	 * qui se défait ne touche pas la nature, qui est celle du document et non celle du lien. Ce qui
	 * n'est pas écrit avec le lien se relit en base, dans la transaction de l'écriture.
	 *
	 * @return string[]
	 */
	private static function prepareNatureByInvoicing(Proof $e, array $properties): array {

		if(
			in_array('invoicing', $properties) === FALSE or
			$e['invoicing']->empty()
		) {
			return [];
		}

		$propertiesRead = array_values(array_diff(['nature', 'edited', 'amount', 'amountDueForPayment', 'vatByRate'], $properties));

		if($propertiesRead !== []) {

			$eProofLocked = Proof::model()
				->select($propertiesRead)
				->whereId($e)
				->getForUpdate();

			foreach($propertiesRead as $property) {
				$e[$property] = $eProofLocked[$property];
			}

		}

		$eInvoicing = \invoicing\Invoicing::model()
			->select(['type', 'priceIncludingVat'])
			->whereId($e['invoicing'])
			->get();

		$nature = self::getNatureByType($eInvoicing['type'], $eInvoicing['priceIncludingVat']);

		if(
			$e['edited']->value(Proof::NATURE) or
			$e['nature'] === $nature or
			self::isSignEdited($e, $nature)
		) {
			return [];
		}

		$e['nature'] = $nature;

		return array_merge(['nature'], self::prepareSign($e));

	}

	// Un HEIC arrive converti en JPEG par `build()` : son nom suit, pour qu'il se télécharge et
	// s'ouvre comme ce qu'il est devenu.
	private static function convertName(Proof $e): void {

		$e->expects(['fileName', 'type']);

		// Un HEIC passe en JPEG, et un PNG trop lourd aussi, réduit sur le serveur (`FileLib::reducePhoto()`)
		if($e['type'] === Proof::JPEG) {
			$e['fileName'] = preg_replace('/\.(heic|heif|png)$/i', '.jpg', $e['fileName']);
		}

	}

	public static function restore(Proof $e): void {

		$e->expects(['reading']);

		$e['status'] = Proof::ACTIVE;
		$e['deletedAt'] = NULL;

		Proof::model()->beginTransaction();

			self::update($e, ['status', 'deletedAt']);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_UNTRASH, $e);

			if($e['reading'] === Proof::READING) {
				ReadLib::push($e);
			}

		Proof::model()->commit();

	}

	/**
	 * Supprime un justificatif sans rattachement (R-24). Quand l'offre conserve les fichiers, il passe
	 * d'abord par la corbeille pour `ProofSetting::TRASH_DAYS` jours (CL-56) ; sinon il disparaît.
	 * Retiré depuis le panneau de dépôt (`$cancel`), un dépôt annulé disparaît sans corbeille
	 * (`DepositLib::isCancelled()`, G3-8) ; depuis la liste ou la fiche, jamais.
	 *
	 * `$deposit` : supprimé par son déposant depuis « Mes justificatifs », il est aussi refusé une fois
	 * rangé dans un dossier (DM-4), que la comptabilité a pu faire depuis l'écran de son déposant.
	 */
	public static function delete(Proof $e, bool $cancel = FALSE, bool $deposit = FALSE): void {

		$e->expects(['id']);

		Proof::model()->beginTransaction();

			$refusal = self::lockForDelete($e, $deposit);

			if($refusal === 'status') {

				Proof::model()->commit();
				Proof::fail('delete.status');

				return;

			}

			if($refusal === 'folder') {

				Proof::model()->commit();
				Proof::fail('delete.folder');

				return;

			}

			if($refusal === 'documented') {

				Proof::model()->commit();
				Proof::fail('delete.documented');

				return;

			}

			if($refusal === 'attached') {

				Proof::model()->commit();
				Proof::fail('delete.attached', ['canWrite' => $e->canWrite()]);

				return;

			}

			if($refusal === 'declared') {

				Proof::model()->commit();
				Proof::fail('delete.declared', ['canWrite' => $e->canWrite()]);

				return;

			}

			if(
				self::acceptStorage(\structure\Structure::getConnected()) and
				($cancel === FALSE or DepositLib::isCancelled($e) === FALSE)
			) {

				$e['status'] = Proof::DELETED;
				$e['deletedAt'] = \Clock::datetime();

				self::update($e, ['status', 'deletedAt']);

				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_TRASH, $e);

			} else {

				\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_DELETE, $e);

				self::remove($e);

				MatchLib::matchRelated($e);

			}

		Proof::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Le fichier choisi en saisissant une écriture (`journal/operation`), déposé et rattaché à son groupe
	 * dans la transaction de la page. Il n'est pas lu : la pièce est jointe, elle ne remplit rien.
	 * Les deux refus viennent avant la création, donc avant tout envoi au stockage. Un groupe n'en
	 * reçoit qu'un : l'écran n'offre le geste qu'à un groupe sans justificatif, ou en retirant le seul
	 * qu'il porte (`deleteByOperation()`), et un envoi qui l'ignore ne passe pas.
	 */
	public static function createByHash(Proof $e, File $eFile, string $hash): void {

		if(OperationLib::isAttachable($hash) === FALSE) {
			Operation::fail('hash.attachable', wrapper: 'proofFile');
			return;
		}

		if(OperationLib::getByHash($hash)->notEmpty()) {
			throw new \NotExpectedAction('Hash already justified');
		}

		// Avant create(), qui refuserait aussi, pour poser le message sur le champ du fichier.
		$trialMax = self::getTrialDepositMax(\structure\Structure::getConnected());

		if($trialMax !== NULL) {
			Proof::fail('trialMax', ['max' => $trialMax], wrapper: 'proofFile');
			return;
		}

		self::create($e, $eFile, read: FALSE);

		$fw = new \FailWatch();

		$eProofOperation = new Operation();
		$eProofOperation->build(OperationLib::getPropertiesCreate(), [
			'proof' => $e['id'],
			'hash' => $hash,
		]);

		// Un refus reste au FailWatch de la page, dont la transaction le défait : lever ici sortirait sans l'annuler
		if($fw->ok()) {
			OperationLib::create($eProofOperation);
		}

	}

	/**
	 * Retire le justificatif d'un groupe d'écritures en saisissant l'écriture : le rattachement est
	 * défait, puis le justificatif part à la corbeille (décidé le 2026-11-12). `delete()` relit sous
	 * verrou ce qui le retient encore, et ses refus vont au `FailWatch` de l'appelant, qui défait alors
	 * le détachement avec sa transaction.
	 */
	public static function deleteByOperation(Operation $eProofOperation): void {

		$eProofOperation->expects(['id', 'proof', 'hash']);

		OperationLib::delete($eProofOperation);

		self::delete($eProofOperation['proof']);

	}

	/**
	 * Supprime le justificatif s'il est libre, et le laisse sinon, sans rien refuser : pour qui le
	 * détache sans demander sa disparition, comme le remplacement d'un procès-verbal d'affectation
	 * (`ResultAllocationLib::storeProof()`). La règle est celle de delete(), lue sous le même verrou.
	 */
	public static function deleteIfFree(Proof $e): void {

		Proof::model()->beginTransaction();

			if(self::lockForDelete($e) === NULL) {
				self::delete($e);
			}

		Proof::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Ce qui refuse la suppression, relu sous verrou dans la transaction de l'appelant : `status`,
	 * `folder` pour un déposant, `documented`, `attached`, `declared`, ou NULL si le justificatif est libre. `acceptDelete()` a lu le
	 * justificatif avant la transaction : une écriture, un rattachement, une citation dans une demande de
	 * remboursement de TVA ou une suppression validés entre-temps ne s'y voient pas.
	 */
	private static function lockForDelete(Proof $e, bool $deposit = FALSE): ?string {

		// Le jumeau se verrouille avant le doublon : sa propre mise à la corbeille le verrouille puis écrit le doublon
		// (`MatchLib::matchRelated()`), et l'ordre inverse les ferait s'attendre l'un l'autre
		// `$e` vient de l'appelant, avec ou sans `duplicateOf` : relu en base
		$eProofDuplicate = Proof::model()
			->select(['duplicateOf'])
			->whereId($e)
			->get();

		if($eProofDuplicate->notEmpty() and $eProofDuplicate['duplicateOf']->notEmpty()) {
			Proof::model()
				->select(['id'])
				->whereId($eProofDuplicate['duplicateOf'])
				->getForUpdate();
		}

		$eProofLocked = Proof::model()
			->select([
				'id', 'status', 'number', 'date', 'fileName', 'folder', 'customFolder',
				'isAttached' => self::getAttachedOrAssetSql(),
				'declared' => self::getDeclaredSql(),
			])
			->whereId($e)
			->getForUpdate();

		if($eProofLocked->empty() or $eProofLocked['status'] !== Proof::ACTIVE) {
			return 'status';
		}

		// Les rattachements se recomptent par des lectures verrouillantes : une sous-requête d'un `FOR UPDATE`
		// lit la vue de la transaction, qui ignore un rattachement validé pendant l'attente du verrou. Ce
		// verrou est celui que prend attach() avant d'écrire, si bien qu'aucun ne peut plus survenir ensuite.
		$eProofLocked['attached'] = (
			Cashflow::model()->whereProof($eProofLocked)->option('for-update')->exists() or
			Cash::model()->whereProof($eProofLocked)->option('for-update')->exists() or
			Operation::model()->whereProof($eProofLocked)->option('for-update')->exists()
		);

		if(
			$deposit and
			($eProofLocked['folder'] !== NULL or $eProofLocked['customFolder']->notEmpty())
		) {
			return 'folder';
		}

		self::fillDocumented(new \Collection([$eProofLocked]), forUpdate: TRUE);

		if($eProofLocked['documented']) {
			return 'documented';
		}

		// Joint à une immobilisation, un dépôt paraît rapproché à son déposant (`isAttached`), et se
		// refuse comme tel ; la comptabilité, elle, garde le geste qu'elle avait.
		if(
			$eProofLocked['attached'] or
			($deposit and $eProofLocked['isAttached'])
		) {
			return 'attached';
		}

		if($eProofLocked['declared']) {
			return 'declared';
		}

		return NULL;

	}

	/**
	 * Efface les fichiers présents et garde le justificatif, son lien et ce qu'on en sait (D2). Un
	 * justificatif dont une page a été rendue est encore marqué effacé : ses autres pages manquent.
	 */
	public static function erase(Proof $e): void {

		$e->expects(['id']);

		Proof::model()->beginTransaction();

			FileLib::eraseByProof($e);

			$e['erasedAt'] = \Clock::datetime();

			Proof::model()
				->select(['erasedAt'])
				->update($e);

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_PROOF_ERASE, $e);

		Proof::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

	/**
	 * Efface les fichiers dont la fin de conservation date de `ProofSetting::ERASE_DELAY_MONTHS` mois (D2,
	 * décidé le 2026-10-03, compté depuis le dépôt le 2026-11-05) ; la phrase de l'offre tient lieu de
	 * préavis (R-28).
	 *
	 * Une structure en Pilotage voit d'abord ses fichiers portés à dix ans : la tâche de file qui le fait au
	 * passage à Pilotage peut avoir été abandonnée, et l'effacement serait alors définitif.
	 */
	public static function eraseExpired(\structure\Structure $eStructure): int {

		if(self::hasLongStorage($eStructure, \Clock::date())) {
			self::extendStorage();
		}

		$cProof = self::applyStored(Proof::model()->select(['id', 'name', 'fileName']))->getCollection();

		foreach($cProof as $eProof) {
			self::erase($eProof);
		}

		return $cProof->count();

	}

	/** Le jour où ce qui se termine s'efface, `ProofSetting::ERASE_DELAY_MONTHS` mois plus tard. */
	private static function getEraseLimit(): string {

		return date('Y-m-d', \Clock::shift('- '.ProofSetting::ERASE_DELAY_MONTHS.' month'));

	}

	/**
	 * Parmi ces justificatifs, ceux que `eraseExpired()` effacerait hors de leur dossier : ce que la liste
	 * et la fiche disent avant qu'on les en retire (DO-8).
	 */
	public static function getErasableOutsideFolder(array $ids): array {

		if($ids === []) {
			return [];
		}

		return self::getErasableIds(self::applyErasable(new ProofModel()->whereId('IN', $ids)));

	}

	/**
	 * Le rangement de la sélection de la liste, ou des justificatifs d'un dossier qu'on vient de créer :
	 * chacun passe par `build()`, comme le rangement d'un seul. Un justificatif qu'on ne peut plus ranger,
	 * mis à la corbeille depuis qu'on l'a coché, reste de côté sans retenir les autres, d'où un
	 * `FailWatch` par justificatif, comme `SuggestionLib::attachBatch()`. Rend les ids rangés.
	 */
	public static function updateFolderBatch(\Collection $cProof, array $input): array {

		$updated = [];

		foreach($cProof as $eProof) {

			if($eProof->assertFolder() === FALSE) {
				continue;
			}

			$fw = new \FailWatch();

			$properties = new \PropertyList('update');
			$eProof->build(['folder'], $input, $properties);

			if($fw->ok() === FALSE) {
				continue;
			}

			self::update($eProof, $properties->getBuilt());
			$updated[] = $eProof['id'];

		}

		return $updated;

	}

	/**
	 * Ce que dit le panneau avant qu'on détache un justificatif d'une écriture : est-ce ce détachement
	 * qui le livrerait à `eraseExpired()` ? Seul le procès-verbal d'une affectation du résultat est dans
	 * ce cas (R-27d), le rattachement étant ce qui le garde. Un justificatif déjà effaçable ne doit rien
	 * au détachement, le panneau n'a pas à le lui imputer.
	 */
	public static function isErasableWithoutOperation(Operation $eProofOperation): bool {

		$eProofOperation->expects(['proof', 'hash']);

		$isErasable = fn(?string $hashDetached) => self::getErasableIds(self::applyStored(new ProofModel()->whereId($eProofOperation['proof']), $hashDetached)) !== [];

		return (
			$isErasable($eProofOperation['hash']) and
			$isErasable(NULL) === FALSE
		);

	}

	/** Les justificatifs que `$mProof` retient, comme dans `eraseExpired()`. */
	private static function getErasableIds(ProofModel $mProof): array {

		// Comme `eraseExpired()`, qui rallonge d'abord en Pilotage : la fiche annonce ce que la passe fera,
		// même quand la tâche de file du passage à Pilotage n'a pas tourné.
		if(self::hasLongStorage(\structure\Structure::getConnected(), \Clock::date())) {
			$mProof->where(new \Sql('DATE_ADD(m1.retentionDate, INTERVAL '.ProofSetting::STORAGE_YEARS.' YEAR)'), '<=', self::getEraseLimit());
		}

		return $mProof->getColumn('id');

	}

	/**
	 * La passe de nuit sur le parc comptable : une structure en échec n'arrête pas les suivantes.
	 */
	public static function cleanStructures(\Collection $cStructure, \Closure $clean): int {

		$failed = 0;

		foreach($cStructure as $eStructure) {

			try {

				\structure\StructureLib::connectDatabase($eStructure);
				$clean($eStructure);

			} catch(\Throwable $e) {

				// Une exception levée dans une transaction laisse la pile ouverte, et les commit() des
				// structures suivantes n'atteindraient plus MySQL, l'erreur enregistrée comprise.
				Proof::model()->rollBack();

				\dev\ErrorPhpLib::handleException($e);
				$failed++;

			}

		}

		return $failed;

	}

	/**
	 * Les justificatifs que `eraseExpired()` efface : leur fichier est encore là et leur fin de conservation
	 * (`expiresAt`) date de `ProofSetting::ERASE_DELAY_MONTHS` mois.
	 *
	 * Un justificatif rangé dans un dossier n'est jamais effacé tant qu'il y reste (DO-8) : un contrat en
	 * cours sert tant qu'il court, quelle que soit sa date de dépôt. Un document d'immobilisation se garde
	 * tant qu'un de ses biens est à l'actif, puis la durée fixée au dépôt, comptée depuis la sortie du bien
	 * (IM-6, décidé le 2026-11-05) : un bien gardé plus longtemps que la conservation de sa facture en a
	 * encore besoin à sa cession. Le procès-verbal d'une affectation du résultat se garde tant qu'il est
	 * rattaché à ses écritures, quelle que soit l'offre (R-27d) : avant les justificatifs, il vivait dans les
	 * pièces de l'exercice, qui ne s'effacent jamais. `$hashDetached` dit ce que deviendrait le justificatif
	 * sans ce rattachement-là.
	 */
	public static function applyStored(ProofModel $mProof, ?string $hashDetached = NULL): ProofModel {

		return self::applyErasable($mProof, $hashDetached)->whereFolder(NULL);

	}

	/** `applyStored()` sans la garde du dossier, pour dire ce qu'un retrait du dossier rendrait effaçable. */
	private static function applyErasable(ProofModel $mProof, ?string $hashDetached = NULL): ProofModel {

		$limit = self::getEraseLimit();

		$mAssetKept = new AssetModel()
			->join(new \asset\AssetModel(), 's1.asset = s2.id')
			->where('s1.proof', new \Sql('m1.id'))
			->or(
				fn() => $this->where('s2.status', 'NOT IN', [\asset\Asset::SOLD, \asset\Asset::SCRAPPED]),
				fn() => $this->where('s2.endedDate', NULL),
				fn() => $this->where(new \Sql('DATE_ADD(s2.endedDate, INTERVAL DATEDIFF(m1.expiresAt, m1.retentionDate) DAY)'), '>', $limit),
			);

		$mAllocationKept = new OperationModel()
			->join(new \financialYear\ResultAllocationModel(), 's1.hash = s2.hash')
			->where('s1.proof', new \Sql('m1.id'))
			->where('s1.hash', '!=', $hashDetached, if: $hashDetached !== NULL);

		return $mProof
			->whereExpiresAt('<=', $limit)
			->where(new FileModel()->whereProof(new \Sql('m1.id'))->whereHash('!=', NULL)->existsSql())
			->whereStatus('!=', Proof::DELETED)
			->where('NOT '.$mAssetKept->existsSql())
			->where('NOT '.$mAllocationKept->existsSql());

	}

	/**
	 * Vide la corbeille des justificatifs supprimés depuis plus de `ProofSetting::TRASH_DAYS` jours, hors
	 * ceux qu'une écriture cite, que purge() refuserait à chaque passage.
	 */
	public static function purgeTrash(): void {

		$cProof = Proof::model()
			->select(['id', 'name', 'number', 'date', 'fileName'])
			->whereStatus(Proof::DELETED)
			->whereDeletedAt('<', date('Y-m-d', \Clock::shift('- '.ProofSetting::TRASH_DAYS.' day')))
			->getCollection();

		self::fillDocumented($cProof);

		foreach($cProof->find(fn(Proof $eProof) => $eProof['documented'] === FALSE) as $eProof) {
			self::purge($eProof, \securing\LogSetting::EVENT_PROOF_PURGE);
		}

	}

	/**
	 * Supprime définitivement un justificatif de la corbeille, à la purge des `ProofSetting::TRASH_DAYS`
	 * jours comme à la demande (R-46), chacune sous son événement. Le statut se relit sous verrou : une
	 * restauration validée depuis la lecture du justificatif le garde, une écriture qui le cite aussi (`fillDocumented()`). Aucun doublon n'est à recalculer,
	 * contrairement à la suppression sans corbeille de delete() : la mise à la corbeille les a libérés.
	 */
	public static function purge(Proof $e, string $event): void {

		$e->expects(['id', 'name', 'fileName']);

		Proof::model()->beginTransaction();

			$eProofLocked = Proof::model()
				->select(['id', 'status', 'number', 'date', 'fileName'])
				->whereId($e)
				->getForUpdate();

			if($eProofLocked->empty() or $eProofLocked['status'] !== Proof::DELETED) {

				Proof::model()->commit();
				Proof::fail('purge.status');

				return;

			}

			self::fillDocumented(new \Collection([$eProofLocked]));

			if($eProofLocked['documented']) {

				Proof::model()->commit();
				Proof::fail('purge.documented');

				return;

			}

			\securing\LogLib::createByValues($event, $e);

			self::remove($e);

		Proof::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

	private static function remove(Proof $e): void {

		Proof::model()->beginTransaction();

			FileLib::removeByProof($e);
			AssetLib::deleteByProof($e);
			SuggestionLib::deleteByProof($e);
			DistinctLib::deleteByProof($e);

			parent::delete($e);

		Proof::model()->commit();

		\media\ProofFileLib::deleteFiles();

	}

}
?>
