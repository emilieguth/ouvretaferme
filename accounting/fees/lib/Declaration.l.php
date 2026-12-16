<?php
namespace fees;

/**
 * La déclaration des honoraires d'une année civile. En brouillon, le relevé se calcule (`BeneficiaryLib::getByYear()`)
 * et la fiche du tiers donne l'identité : les tables ne gardent que les choix de la structure. Le dépôt écrit la
 * seule photo de ce qui a été déposé, sur la ligne `History` de l'action, et le relevé déposé se lit dans cette photo.
 */
class DeclarationLib extends DeclarationCrud {

	// Les longueurs de la ligne du bénéficiaire du cahier des charges de la DAS-2, au-delà desquelles une zone est
	// refusée (rejet 314 pour la commune) : nom 30, prénoms 20, raison sociale 50, voie et complément 32, commune 26
	const array IDENTITY_LENGTHS = [
		'lastName' => 30,
		'firstNames' => 20,
		'legalName' => 50,
		'street1' => 32,
		'street2' => 32,
		'city' => 26,
	];

	/**
	 * Les années que le relevé couvre, de la première que le schéma connaît jusqu'à l'année en cours.
	 *
	 * @return list<int>
	 */
	public static function getYears(): array {

		return range(Declaration::model()->getPropertyRange('year')[0], (int)substr(\Clock::date(), 0, 4));

	}

	/**
	 * L'année ouverte par défaut : celle qui se déclare, l'année civile d'avant, ou la première couverte en 2025.
	 */
	public static function getDefaultYear(): int {

		return max(self::getYears()[0], (int)substr(\Clock::date(), 0, 4) - 1);

	}

	public static function getByYear(int $year): Declaration {

		return Declaration::model()
			->select(Declaration::getSelection())
			->whereYear($year)
			->get();

	}

	/**
	 * Les choix de la structure, par tiers : la DSN et la nature choisie pour chaque groupe calculé.
	 *
	 * @return array [id du tiers => ['eBeneficiary' => Beneficiary, 'cAmount' => Collection indexée par groupe calculé]]
	 */
	public static function getChoices(Declaration $eDeclaration): array {

		if($eDeclaration->empty()) {
			return [];
		}

		$cBeneficiary = Beneficiary::model()
			->select([
				'id', 'thirdParty', 'dsn',
				'cAmount' => Amount::model()
					->select(['id', 'beneficiary', 'computedGroup', 'nature', 'amountDeclared'])
					->delegateCollection('beneficiary', 'computedGroup'),
			])
			->whereDeclaration($eDeclaration)
			->getCollection();

		$choices = [];

		foreach($cBeneficiary as $eBeneficiary) {
			$choices[$eBeneficiary['thirdParty']['id']] = [
				'eBeneficiary' => $eBeneficiary,
				'cAmount' => $eBeneficiary['cAmount'],
			];
		}

		return $choices;

	}

	/**
	 * Les affectations de la déclaration : pour chaque écriture sans tiers que la structure compte pour un bénéficiaire,
	 * l'identifiant de ce bénéficiaire.
	 *
	 * @return array [id de l'écriture => id du tiers]
	 */
	public static function getAssignments(Declaration $eDeclaration): array {

		if($eDeclaration->empty()) {
			return [];
		}

		$cAssignment = Assignment::model()
			->select(['operation', 'thirdParty'])
			->whereDeclaration($eDeclaration)
			->getCollection();

		$assignments = [];

		foreach($cAssignment as $eAssignment) {
			$assignments[$eAssignment['operation']['id']] = $eAssignment['thirdParty']['id'];
		}

		return $assignments;

	}

	/**
	 * La photo du dernier dépôt, NULL si la déclaration n'a jamais été déposée. Elle survit à la réouverture : ce qui a
	 * été reporté sur le site des impôts reste lisible.
	 */
	public static function getSnapshot(Declaration $eDeclaration): ?array {

		if($eDeclaration->empty()) {
			return NULL;
		}

		$eHistory = History::model()
			->select(['snapshot'])
			->whereDeclaration($eDeclaration)
			->whereAction(History::DECLARE)
			->sort(['id' => SORT_DESC])
			->get();

		return $eHistory->empty() ? NULL : $eHistory['snapshot'];

	}

	/**
	 * Déclare ou non un bénéficiaire en DSN, choix qui écarte sa ligne du dépôt sans écarter ses sommes du relevé.
	 */
	public static function updateDsn(int $year, \thirdParty\ThirdParty $eThirdParty, bool $dsn): void {

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockDraft($year);

			if($eDeclaration->empty()) {
				return;
			}

			$eBeneficiary = self::getOrCreateBeneficiary($eDeclaration, $eThirdParty);
			$eBeneficiary['dsn'] = $dsn;

			BeneficiaryLib::update($eBeneficiary, ['dsn']);

		Declaration::model()->commit();

	}

	/**
	 * La nature d'un groupe calculé, ou un autre montant que celui que le relevé calcule : `$property` dit lequel des deux
	 * le geste écrit, l'autre restant tel qu'il est. Un groupe sans choix enregistré prend la nature que son compte propose,
	 * et un montant sur un groupe sans nature proposée attend que la nature soit choisie.
	 */
	public static function updateAmount(int $year, \thirdParty\ThirdParty $eThirdParty, Amount $eAmount, string $property): void {

		$eAmount->expects(['computedGroup', $property]);

		// Refusé avant la transaction, qui créerait la déclaration et le bénéficiaire d'un geste qui n'écrit rien
		if(
			$property === 'amountDeclared' and
			$eAmount['computedGroup'] === Amount::UNPROPOSED and
			self::hasAmount($year, $eThirdParty, Amount::UNPROPOSED) === FALSE
		) {
			Amount::fail('nature.missing');
			return;
		}

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockDraft($year);

			if($eDeclaration->empty()) {
				return;
			}

			// Relu sous le verrou, avant de créer le bénéficiaire : seule la déclaration en brouillon peut rester
			if(
				$property === 'amountDeclared' and
				$eAmount['computedGroup'] === Amount::UNPROPOSED and
				self::hasAmount($year, $eThirdParty, Amount::UNPROPOSED) === FALSE
			) {
				Amount::fail('nature.missing');
				Declaration::model()->commit();
				return;
			}

			$eBeneficiary = self::getOrCreateBeneficiary($eDeclaration, $eThirdParty);

			$eAmountExisting = Amount::model()
				->select(['id'])
				->whereBeneficiary($eBeneficiary)
				->whereComputedGroup($eAmount['computedGroup'])
				->get();

			if($eAmountExisting->empty()) {

				if($property === 'amountDeclared') {
					$eAmount['nature'] = $eAmount['computedGroup'];

				} else {
					$eAmount['amountDeclared'] = NULL;
				}

				$eAmount['beneficiary'] = $eBeneficiary;
				AmountLib::create($eAmount);

			} else {
				$eAmount['id'] = $eAmountExisting['id'];
				AmountLib::update($eAmount, [$property]);
			}

		Declaration::model()->commit();

	}

	/**
	 * L'écriture de l'année que la structure peut compter pour un bénéficiaire, avec la somme que le relevé en retient :
	 * une écriture sans tiers, qu'aucune affectation ne compte encore et qui ne se modifie plus, celle qui se modifie
	 * se rattachant à son tiers (`BeneficiaryLib::getUpdatable()`, que suit le geste « Rattacher »). NULL sinon, le refus
	 * posé.
	 */
	public static function getAssignable(int $year, \journal\Operation $eOperation): ?array {

		$report = BeneficiaryLib::getByYear($year);
		$details = array_filter($report['withoutThirdParty']['operations'], fn(array $detail) => $detail['eOperation']['id'] === $eOperation['id']);

		if($details === []) {
			Assignment::fail('operation.check');
			return NULL;
		}

		// getUpdatable() relit l'exercice et les rapprochements de l'écriture, que l'appelant a parfois déjà chargés : trois
		// lectures d'une ligne, pour garder une seule règle de ce qui se modifie avec le Contrôle et la clôture
		if(BeneficiaryLib::getUpdatable([$eOperation['id']])[$eOperation['id']]) {
			Assignment::fail('operation.updatable');
			return NULL;
		}

		$detail = array_first($details);
		$detail['amount'] = round(array_sum(array_column($details, 'amount')), 2);

		return $detail;

	}

	/**
	 * Compte pour un bénéficiaire une écriture sans tiers qui ne se modifie plus, sans toucher à l'écriture. Une
	 * affectation restée sur l'écriture après la suppression de son tiers est remplacée.
	 */
	public static function assign(int $year, Assignment $eAssignment): void {

		$eAssignment->expects(['operation', 'thirdParty']);

		// Refusé avant la transaction, qui créerait la déclaration de l'année d'un geste qui n'écrit rien
		if(self::getAssignable($year, $eAssignment['operation']) === NULL) {
			return;
		}

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockDraft($year);

			if($eDeclaration->empty()) {
				return;
			}

			// Relu sous le verrou : une autre affectation ou un tiers posé entre-temps l'emporte
			if(self::getAssignable($year, $eAssignment['operation']) === NULL) {
				Declaration::model()->commit();
				return;
			}

			$eAssignmentStale = self::getAssignment($eDeclaration, $eAssignment['operation']);

			if($eAssignmentStale->notEmpty()) {
				AssignmentLib::delete($eAssignmentStale);
			}

			$eAssignment['declaration'] = $eDeclaration;

			AssignmentLib::create($eAssignment);

		Declaration::model()->commit();

	}

	/**
	 * Retire l'affectation d'une écriture, qui revient parmi les écritures sans tiers. Une année sans déclaration n'a
	 * rien à retirer, et n'en reçoit pas.
	 */
	public static function unassign(int $year, \journal\Operation $eOperation): void {

		if(self::getByYear($year)->empty()) {
			return;
		}

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockDraft($year);

			if($eDeclaration->empty()) {
				return;
			}

			$eAssignment = self::getAssignment($eDeclaration, $eOperation);

			if($eAssignment->notEmpty()) {
				AssignmentLib::delete($eAssignment);
			}

		Declaration::model()->commit();

	}

	/**
	 * Dépose la déclaration : efface les choix des tiers sortis du relevé, passe la déclaration en `DECLARED` et écrit
	 * la photo de ce qui est déposé. Les affectations restent, celles d'un tiers sorti du relevé comprises : elles disent
	 * à qui la somme a été versée, et l'écriture ne revient pas au Contrôle d'une année déclarée. Refusé tant qu'un
	 * bénéficiaire retenu a des sommes sans nature.
	 */
	public static function declare(int $year): void {

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockDraft($year);

			if($eDeclaration->empty()) {
				return;
			}

			$report = BeneficiaryLib::getByYear($year);
			$retained = BeneficiaryLib::getRetained($report);

			if(array_any($retained, fn(array $beneficiary) => $beneficiary['isNatureMissing'])) {
				Declaration::fail('nature.missing');
				Declaration::model()->commit();
				return;
			}

			$choices = self::getChoices($eDeclaration);

			foreach($choices as $thirdParty => $choice) {

				if(array_key_exists($thirdParty, $retained) === FALSE) {
					self::deleteChoice($choice['eBeneficiary']);
				}

			}

			$eDeclaration['status'] = Declaration::DECLARED;
			self::update($eDeclaration, ['status']);

			HistoryLib::create(new History([
				'declaration' => $eDeclaration,
				'action' => History::DECLARE,
				'snapshot' => self::buildSnapshot($retained, self::getChoices($eDeclaration)),
			]));

		Declaration::model()->commit();

	}

	/**
	 * Rouvre une déclaration déposée : le calcul refait foi, la photo du dépôt reste sur sa ligne d'historique.
	 */
	public static function reopen(int $year): void {

		Declaration::model()->beginTransaction();

			$eDeclaration = self::lockByYear($year);

			if($eDeclaration->acceptReopen() === FALSE) {
				Declaration::fail('status.draft');
				Declaration::model()->commit();
				return;
			}

			$eDeclaration['status'] = Declaration::DRAFT;
			self::update($eDeclaration, ['status']);

			HistoryLib::create(new History([
				'declaration' => $eDeclaration,
				'action' => History::REOPEN,
				'snapshot' => NULL,
			]));

		Declaration::model()->commit();

	}

	/**
	 * Complète par l'annuaire les fiches des bénéficiaires retenus auxquelles manque ce que le dépôt demande
	 * (`BeneficiaryLib::getMissing()`), `FeesSetting::DIRECTORY_CALLS` fiches au plus, la requête web attendant les
	 * réponses. Une fiche que l'annuaire n'a pas su compléter est écartée des gestes suivants pendant
	 * `FeesSetting::DIRECTORY_RETRY` secondes : sans cela, les mêmes fiches resteraient en tête de chaque geste, et un
	 * nouveau geste ne reprendrait jamais les suivantes. La structure complète une fiche écartée sur la fiche du tiers.
	 * Seule une fiche dont chaque appel a reçu une réponse lue est écartée : une requête web qui a passé son temps
	 * (`\thirdParty\ThirdPartyLib::isDirectoryOpen()`) a pu en sauter, un annuaire ou un geo.api.gouv.fr injoignable n'a
	 * rien dit de la fiche, et ces fiches restent au geste suivant.
	 * Une valeur posée n'est jamais remplacée (`\thirdParty\ThirdPartyLib::completeFromDirectory()`).
	 *
	 * @return int Les fiches complétées
	 */
	public static function completeFromDirectory(int $year, ?\Closure $directory = NULL, ?\Closure $place = NULL): int {

		$eDeclaration = self::getByYear($year);

		if($eDeclaration->notEmpty() and $eDeclaration->acceptUpdate() === FALSE) {
			Declaration::fail('status.declared');
			return 0;
		}

		$incomplete = array_filter(
			BeneficiaryLib::getRetained(BeneficiaryLib::getByYear($year)),
			fn(array $beneficiary) => (
				$beneficiary['missing'] !== [] and
				\Cache::redis()->get(self::getDirectoryFailedKey($beneficiary['eThirdParty'])) === FALSE
			)
		);

		$completed = 0;

		foreach(array_slice($incomplete, 0, FeesSetting::DIRECTORY_CALLS, TRUE) as $beneficiary) {

			if(\thirdParty\ThirdPartyLib::isDirectoryOpen() === FALSE) {
				break;
			}

			if(\thirdParty\ThirdPartyLib::completeFromDirectory($beneficiary['eThirdParty'], $directory, $place, $answered) !== []) {
				$completed++;
			} else if($answered and \thirdParty\ThirdPartyLib::isDirectoryOpen()) {
				// Redis ne garde pas de booléen : la clé porte 1, seule sa présence compte
				\Cache::redis()->set(self::getDirectoryFailedKey($beneficiary['eThirdParty']), 1, FeesSetting::DIRECTORY_RETRY);
			}

		}

		return $completed;

	}

	// Un identifiant de tiers n'est unique que dans sa structure : la clé porte les deux
	public static function getDirectoryFailedKey(\thirdParty\ThirdParty $eThirdParty): string {
		return 'fees-directory-failed-'.\structure\Structure::getConnected()['id'].'-'.$eThirdParty['id'];
	}

	/**
	 * Ce que le relevé déclare pour chaque groupe calculé d'un bénéficiaire : la nature choisie, sinon celle que son compte
	 * propose (NULL pour un compte qui n'en propose pas), et le montant choisi, sinon le montant calculé.
	 */
	public static function getDeclared(array $groups, \Collection $cAmount): array {

		$declared = [];

		foreach($groups as $group => $computed) {

			$eAmount = $cAmount->offsetExists($group) ? $cAmount[$group] : new Amount();

			$declared[$group] = [
				'nature' => $eAmount->empty() ? (($group === Amount::UNPROPOSED) ? NULL : $group) : $eAmount['nature'],
				'amount' => ($eAmount->empty() or $eAmount['amountDeclared'] === NULL) ? $computed : $eAmount['amountDeclared'],
			];

		}

		return $declared;

	}

	/**
	 * La photo du dépôt : par bénéficiaire retenu, l'identité aux longueurs du cahier des charges, la DSN, et par nature
	 * le montant calculé et le montant déposé. Deux groupes portés à la même nature s'additionnent, une nature ne
	 * paraissant qu'une fois par bénéficiaire. Le pays se garde en code ISO, aucun identifiant de la base commune.
	 */
	public static function buildSnapshot(array $retained, array $choices): array {

		$countries = array_values(array_unique(array_filter(array_map(
			fn(array $beneficiary) => $beneficiary['eThirdParty']['country']->empty() ? NULL : $beneficiary['eThirdParty']['country']['id'],
			$retained
		))));

		$cCountry = \user\CountryLib::getByIds($countries, ['id', 'code'], index: 'id');

		$beneficiaries = [];

		foreach($retained as $thirdParty => $beneficiary) {

			$eThirdParty = $beneficiary['eThirdParty'];
			$cAmount = $choices[$thirdParty]['cAmount'] ?? new \Collection();

			$amounts = [];
			$declaredByGroup = self::getDeclared($beneficiary['groups'], $cAmount);

			foreach($beneficiary['groups'] as $group => $computed) {

				// declare() refuse un relevé dont une nature reste à choisir : la nature n'est NULL qu'hors de lui
				$nature = $declaredByGroup[$group]['nature'] ?? $group;
				$declared = $declaredByGroup[$group]['amount'];

				$amounts[$nature] ??= ['computed' => 0.0, 'declared' => 0.0];
				$amounts[$nature]['computed'] = round($amounts[$nature]['computed'] + $computed, 2);
				$amounts[$nature]['declared'] = round($amounts[$nature]['declared'] + $declared, 2);

			}

			$eCountry = $eThirdParty['country']->empty() ? new \user\Country() : $cCountry[$eThirdParty['country']['id']];

			$beneficiaries[] = [
				'thirdParty' => $thirdParty,
				'type' => $eThirdParty['type'],
				'lastName' => self::cut($eThirdParty['lastName'], 'lastName'),
				'firstNames' => self::cut($eThirdParty['firstNames'], 'firstNames'),
				'legalName' => self::cut($eThirdParty['legalName'] ?? $eThirdParty['name'], 'legalName'),
				'siret' => $eThirdParty['siret'],
				'profession' => $eThirdParty['profession'],
				'street1' => self::cut($eThirdParty['legalStreet1'], 'street1'),
				'street2' => self::cut($eThirdParty['legalStreet2'], 'street2'),
				'postcode' => $eThirdParty['legalPostcode'],
				'cityCode' => $eThirdParty['legalCityCode'],
				'city' => self::cut($eThirdParty['legalCity'], 'city'),
				'country' => $eCountry->empty() ? NULL : $eCountry['code'],
				'dsn' => ($choices[$thirdParty]['eBeneficiary']['dsn'] ?? FALSE),
				'amounts' => $amounts,
			];

		}

		return [
			'version' => FeesSetting::SNAPSHOT_VERSION,
			'beneficiaries' => $beneficiaries,
		];

	}

	private static function cut(?string $value, string $zone): ?string {
		return ($value === NULL) ? NULL : mb_substr($value, 0, self::IDENTITY_LENGTHS[$zone]);
	}

	private static function lockByYear(int $year): Declaration {

		return Declaration::model()
			->select(Declaration::getSelection())
			->whereYear($year)
			->option('for-update')
			->get();

	}

	/**
	 * La déclaration de l'année relue sous verrou, née au premier choix, et vide quand elle est déposée : le refus est
	 * alors posé et la transaction refermée sur sa lecture.
	 */
	private static function lockDraft(int $year): Declaration {

		$eDeclaration = self::lockByYear($year);

		if($eDeclaration->empty()) {

			$eDeclaration = new Declaration([
				'year' => $year,
				'status' => Declaration::DRAFT,
			]);

			self::create($eDeclaration);

			return $eDeclaration;

		}

		if($eDeclaration->acceptUpdate() === FALSE) {
			Declaration::fail('status.declared');
			Declaration::model()->commit();
			return new Declaration();
		}

		return $eDeclaration;

	}

	/** Si la structure a déjà enregistré un choix pour ce groupe calculé du tiers. */
	private static function hasAmount(int $year, \thirdParty\ThirdParty $eThirdParty, string $computedGroup): bool {

		$eDeclaration = self::getByYear($year);

		if($eDeclaration->empty()) {
			return FALSE;
		}

		return Amount::model()
			->whereComputedGroup($computedGroup)
			->whereBeneficiary('IN', new BeneficiaryModel()
				->select('id')
				->whereDeclaration($eDeclaration)
				->whereThirdParty($eThirdParty)
				->getSql())
			->exists();

	}

	private static function getAssignment(Declaration $eDeclaration, \journal\Operation $eOperation): Assignment {

		return Assignment::model()
			->select(['id'])
			->whereDeclaration($eDeclaration)
			->whereOperation($eOperation)
			->get();

	}

	private static function getOrCreateBeneficiary(Declaration $eDeclaration, \thirdParty\ThirdParty $eThirdParty): Beneficiary {

		$eBeneficiary = Beneficiary::model()
			->select(['id', 'dsn'])
			->whereDeclaration($eDeclaration)
			->whereThirdParty($eThirdParty)
			->get();

		if($eBeneficiary->empty()) {

			$eBeneficiary = new Beneficiary([
				'declaration' => $eDeclaration,
				'thirdParty' => $eThirdParty,
				'dsn' => FALSE,
			]);

			BeneficiaryLib::create($eBeneficiary);

		}

		return $eBeneficiary;

	}

	private static function deleteChoice(Beneficiary $eBeneficiary): void {

		foreach($eBeneficiary['cAmount'] as $eAmount) {
			AmountLib::delete($eAmount);
		}

		BeneficiaryLib::delete($eBeneficiary);

	}

}
?>
