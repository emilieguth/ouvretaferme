<?php
namespace structure;

/**
 * Les réglages commerciaux (documents, factures, caisse, cagnottes, TVA par défaut des produits)
 * vivent dans `selling\Configuration`, absente de la version publique.
 *
 * Les réglages de production (saisons, rotations, planches par défaut) vivent dans `map\Configuration`.
 */
class ConfigurationLib extends ConfigurationCrud {

	use ConfLib;

	const HAS_VAT_ENABLED = 'structureHasVatEnabled';

	/**
	 * Le numéro de TVA fait partie de l'identité légale, et se ferme avec elle (`StructureSetting::$legalOpen`).
	 * L'assujettissement et l'exigibilité restent ouverts : ce sont des choix de la structure.
	 */
	public static function getPropertiesVat(): array {

		if(StructureSetting::$legalOpen) {
			return ['hasVat', 'vatNumber', 'vatChargeability', 'vatDebitsOption'];
		}

		return ['hasVat', 'vatChargeability', 'vatDebitsOption'];

	}

	/**
	 * Une structure qui se déclare redevable de la TVA donne aussi son numéro, que ses factures portent : le formulaire
	 * qui ne pose que la redevabilité le demande à côté, prérempli pour qu'une réponse « non » ne l'efface pas.
	 */
	public static function getPropertiesHasVat(): array {

		if(StructureSetting::$legalOpen) {
			return ['hasVat', 'vatNumber'];
		}

		return ['hasVat'];

	}

	/**
	 * L'organisme certificateur s'imprime sur les documents de vente : seule une structure qui en
	 * émet le renseigne, depuis son profil.
	 */
	public static function getPropertiesAdministrative(Structure $eStructure): array {

		if(
			$eStructure->isLegal() and
			$eStructure->acceptDocuments()
		) {
			return ['organicCertifier'];
		}

		return [];

	}

	public static function createForStructure(\structure\Structure $eStructure): void {

		$eStructure->expects(['type', 'legalCountry']);

		$e = new Configuration([
			'structure' => $eStructure,
			'hasVat' => match($eStructure['type']) {
				Structure::SHOP => TRUE,
				Structure::AMAP => FALSE,
				Structure::PRODUCER, Structure::COMMUNITY => NULL
			},
		]);

		self::create($e);

	}

	public static function getConfigurationForDate(Structure $eStructure, string $field, string $date): ?bool {
		return self::getConfigurationForDates($eStructure, $field, [$date])[$date];
	}

	public static function getConfigurationForDates(Structure $eStructure, string $field, array $dates): array {

		// L'exigibilité a son propre historique, qui n'est pas un booléen : getVatChargeabilityByDates()
		if($field !== 'hasVat') {
			return array_fill_keys($dates, $eStructure->conf()[$field]);
		}

		return self::getHasVatByHistory($eStructure, ConfigurationHistoryLib::getByField($eStructure, $field), $dates);

	}

	/**
	 * La redevabilité à chaque date d'après un historique déjà lu : NULL quand l'historique commence après
	 * la date, la configuration quand il n'y en a pas.
	 */
	public static function getHasVatByHistory(Structure $eStructure, \Collection $cConfigurationHistory, array $dates): array {

		$values = [];

		foreach($dates as $date) {

			$eConfigurationHistory = $cConfigurationHistory->find(fn(ConfigurationHistory $e) => $e['effectiveAt'] <= $date, limit: 1, default: new ConfigurationHistory());

			if($eConfigurationHistory->notEmpty()) {
				$values[$date] = $eConfigurationHistory['value']['hasVat'];
			} else if($cConfigurationHistory->notEmpty()) {
				$values[$date] = NULL;
			} else {
				$values[$date] = $eStructure->conf()['hasVat'];
			}

		}

		return $values;

	}

	/**
	 * La valeur d'un réglage en vigueur à une date d'après l'historique, celle du jour quand l'historique ne dit rien à
	 * cette date : un changement daté se compare à elle (Configuration::isHistoryChange()).
	 */
	public static function getValueByDate(Structure $eStructure, string $field, mixed $valueCurrent, string $date, ?\Collection $cConfigurationHistory = NULL): mixed {

		$cConfigurationHistory ??= ConfigurationHistoryLib::getByField($eStructure, $field);

		if($cConfigurationHistory->empty()) {
			return $valueCurrent;
		}

		return match($field) {
			'hasVat' => self::getHasVatByHistory($eStructure, $cConfigurationHistory, [$date])[$date] ?? $valueCurrent,
			'vatChargeability' => self::getVatChargeabilityByDate($eStructure, $date, $cConfigurationHistory),
		};

	}

	/**
	 * La redevabilité par tranches, de la plus ancienne à la plus récente, pour un écran qui la relit à chaque date
	 * saisie sans revenir au serveur : chaque tranche vaut de son `from` à celui de la suivante. La première part de
	 * NULL et porte ce que `getHasVatByHistory()` rend avant tout historique, NULL quand il en existe un, la
	 * configuration sinon. L'historique est celui que rend `ConfigurationHistoryLib::getByField()`.
	 *
	 * @return array<array{from: ?string, hasVat: ?bool}>
	 */
	public static function getHasVatTimeline(Structure $eStructure, \Collection $cConfigurationHistory): array {

		$periods = [
			['from' => NULL, 'hasVat' => $cConfigurationHistory->empty() ? $eStructure->conf()['hasVat'] : NULL],
		];

		// L'historique se lit du plus récent au plus ancien (`getByField()`)
		foreach($cConfigurationHistory->reverse() as $eConfigurationHistory) {
			$periods[] = ['from' => $eConfigurationHistory['effectiveAt'], 'hasVat' => $eConfigurationHistory['value']['hasVat']];
		}

		return $periods;

	}

	/**
	 * L'assujettissement à la TVA à une date, pour qui a besoin d'un booléen. `hasVat` est nullable
	 * depuis le 2026-09-13 et NULL dit que la structure n'a pas encore répondu à la question : elle
	 * n'est donc pas assujettie tant qu'elle n'a pas dit oui. Les écrans qui distinguent l'absence de
	 * réponse passent par getConfigurationForDate(), qui la leur rend.
	 */
	public static function getHasVatByDate(Structure $eStructure, string $date): bool {

		return (self::getConfigurationForDate($eStructure, 'hasVat', $date) === TRUE);

	}

	/**
	 * La TVA d'une livraison est-elle exigible dès la livraison, à cette date ? Assujettie et sur les débits.
	 */
	public static function getVatOnDebitsByDate(Structure $eStructure, string $date): bool {

		return (
			self::getHasVatByDate($eStructure, $date) and
			self::getVatChargeabilityByDate($eStructure, $date) === Configuration::DEBIT
		);

	}

	public static function getVatChargeabilityByDate(Structure $eStructure, string $date, ?\Collection $cConfigurationHistory = NULL): string {
		return self::getVatChargeabilityByDates($eStructure, [$date], $cConfigurationHistory)[$date];
	}

	/**
	 * L'exigibilité de la TVA des ventes à chaque date. L'historique l'emporte sur le réglage du jour,
	 * comme pour hasVat, et se lit dans l'ordre des dates d'effet, pas dans celui de la saisie.
	 *
	 * Une entrée ne s'écrit que sur un changement depuis une valeur déjà posée, et porte la valeur
	 * nouvelle (update()) : avant la première entrée valait donc l'autre valeur, celle qu'elle a
	 * remplacée. Sans historique, le réglage du jour vaut pour toutes les dates.
	 *
	 * Une entrée supprimée depuis le panneau d'historique ne réaligne pas les autres entrées : la lecture
	 * ne rend que ce que celles qui restent disent (ConfigurationHistoryLib::cancel()).
	 *
	 * Un appelant qui lit beaucoup de dates passe l'historique qu'il a lu une fois
	 * (ConfigurationHistoryLib::getByField()), sinon il est lu ici.
	 */
	public static function getVatChargeabilityByDates(Structure $eStructure, array $dates, ?\Collection $cConfigurationHistory = NULL): array {

		$cConfigurationHistory ??= ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		if($cConfigurationHistory->empty()) {
			return array_fill_keys($dates, $eStructure->conf()['vatChargeability']);
		}

		// getByField() rend l'historique de la plus récente à la plus ancienne date d'effet, et un appelant passe le
		// sien tel qu'il l'a lu de là : la dernière entrée est la plus ancienne, et la première trouvée la plus récente
		$vatChargeabilityBefore = self::getVatChargeabilityBefore($cConfigurationHistory);

		$values = [];

		foreach($dates as $date) {

			$eConfigurationHistory = $cConfigurationHistory->find(fn(ConfigurationHistory $e) => $e['effectiveAt'] <= $date, limit: 1, default: new ConfigurationHistory());

			$values[$date] = $eConfigurationHistory->notEmpty() ? $eConfigurationHistory['value']['vatChargeability'] : $vatChargeabilityBefore;

		}

		return $values;

	}

	/**
	 * L'exigibilité d'avant le premier changement de son historique, celle qu'il a remplacée : une entrée ne s'écrit que
	 * sur un changement depuis une valeur déjà posée (getVatChargeabilityByDates()).
	 *
	 * @param \Collection $cConfigurationHistory Les choix en vigueur, du plus récent au plus ancien, au moins un
	 */
	public static function getVatChargeabilityBefore(\Collection $cConfigurationHistory): string {

		return match($cConfigurationHistory->last()['value']['vatChargeability']) {
			Configuration::CASH => Configuration::DEBIT,
			Configuration::DEBIT => Configuration::CASH,
		};

	}

	/**
	 * L'exigibilité vaut-elle cette valeur un jour au moins entre deux dates, bornes comprises ?
	 *
	 * @param \Collection|null $cConfigurationHistory L'historique de l'exigibilité, pour l'appelant qui l'a déjà lu
	 */
	public static function hasVatChargeabilityDuring(Structure $eStructure, string $vatChargeability, string $startDate, string $endDate, ?\Collection $cConfigurationHistory = NULL): bool {

		return in_array($vatChargeability, self::getVatChargeabilitiesDuring($eStructure, $startDate, $endDate, $cConfigurationHistory), TRUE);

	}

	/**
	 * L'exigibilité entre deux dates, bornes comprises : celle du premier jour, puis chacun de ses changements à sa date
	 * d'effet. Elle ne change qu'aux dates d'effet de son historique : il suffit de la lire au début et à chacune.
	 *
	 * @param \Collection|null $cConfigurationHistory L'historique de l'exigibilité, pour l'appelant qui l'a déjà lu
	 *                                                (ConfigurationHistoryLib::getByField()), sinon il est lu ici
	 * @return array<string, string> L'exigibilité par date, la première à $startDate, dans l'ordre des dates
	 */
	public static function getVatChargeabilitiesDuring(Structure $eStructure, string $startDate, string $endDate, ?\Collection $cConfigurationHistory = NULL): array {

		$cConfigurationHistory ??= ConfigurationHistoryLib::getByField($eStructure, 'vatChargeability');

		$dates = [$startDate];

		foreach($cConfigurationHistory as $eConfigurationHistory) {

			if($eConfigurationHistory['effectiveAt'] > $startDate and $eConfigurationHistory['effectiveAt'] <= $endDate) {
				$dates[] = $eConfigurationHistory['effectiveAt'];
			}

		}

		$dates = array_unique($dates);
		sort($dates);

		$vatChargeabilities = [];

		// Deux dates d'effet qui se suivent peuvent dire la même valeur, une entrée supprimée depuis le panneau d'historique
		// ne réalignant pas les autres (getVatChargeabilityByDates()) : seul un changement compte
		foreach(self::getVatChargeabilityByDates($eStructure, $dates, $cConfigurationHistory) as $date => $vatChargeability) {

			if(end($vatChargeabilities) !== $vatChargeability) {
				$vatChargeabilities[$date] = $vatChargeability;
			}

		}

		return $vatChargeabilities;

	}

	public static function getHasVatByDates(Structure $eStructure, array $dates): array {

		return array_map(fn(?bool $value) => ($value === TRUE), self::getConfigurationForDates($eStructure, 'hasVat', $dates));

	}

	/**
	 * Les périodes assujetties à la TVA entre deux dates, bornes comprises, chacune en [début, fin].
	 * L'assujettissement ne change qu'aux dates d'effet de son historique : il suffit de le lire au
	 * début de la plage et à chacune de ces dates.
	 */
	public static function getHasVatPeriods(Structure $eStructure, string $startDate, string $endDate): array {
		return self::getHasVatPeriodsByHistory($eStructure, ConfigurationHistoryLib::getByField($eStructure, 'hasVat'), $startDate, $endDate);
	}

	/**
	 * Les mêmes périodes d'après un historique déjà lu, pour l'appelant qui l'interroge aussi à d'autres dates.
	 */
	public static function getHasVatPeriodsByHistory(Structure $eStructure, \Collection $cConfigurationHistory, string $startDate, string $endDate): array {

		$dates = [$startDate];

		foreach($cConfigurationHistory as $eConfigurationHistory) {

			if($eConfigurationHistory['effectiveAt'] > $startDate and $eConfigurationHistory['effectiveAt'] <= $endDate) {
				$dates[] = $eConfigurationHistory['effectiveAt'];
			}

		}

		$dates = array_unique($dates);
		sort($dates);

		$hasVatByDate = array_map(fn(?bool $value) => ($value === TRUE), self::getHasVatByHistory($eStructure, $cConfigurationHistory, $dates));

		$periods = [];

		foreach($dates as $position => $date) {

			if($hasVatByDate[$date] === FALSE) {
				continue;
			}

			$periodEnd = isset($dates[$position + 1]) ? date('Y-m-d', strtotime($dates[$position + 1].' - 1 day')) : $endDate;

			if($periods !== [] and $periods[array_key_last($periods)][1] === date('Y-m-d', strtotime($date.' - 1 day'))) {
				$periods[array_key_last($periods)][1] = $periodEnd;
			} else {
				$periods[] = [$date, $periodEnd];
			}

		}

		return $periods;

	}

	public static function updateEmail(Configuration $e, array $writes): void {

		Configuration::model()->beginTransaction();

			self::update($e, ['emailFooter']);

			foreach($writes as $write) {
				$write();
			}

		Configuration::model()->commit();

	}

	public static function update(Configuration $e, array $properties): void {

		Configuration::model()->beginTransaction();

			$values = [];

			foreach(['hasVat', 'vatChargeability'] as $property) {

				if(in_array($property, $properties) === FALSE) {
					continue;
				}

				$effectiveAt = post_exists($property.'EffectiveAt') ? POST($property.'EffectiveAt') : NULL;

				if(Configuration::isHistoryChange($e['structure'], $property, $e[$property], $e[$property.'Old'], $effectiveAt)) {
					$values[$property] = $e[$property];
				}

				// Une valeur datée à venir ne compte qu'à sa date, qu'elle change l'historique ou le confirme : le réglage
				// garde la valeur du jour, que la tâche de la nuit change le jour dit (synchronizeHistory()). La comptabilité
				// lit l'historique, une vente le réglage du jour de sa création (SaleLib::fillVat()).
				if(self::isFuture($effectiveAt)) {
					$e[$property] = $e[$property.'Old'];
				}

			}

			$becomesVatLiableAt = self::getBecomesVatLiableAt($e, $properties, $values);

			parent::update($e, $properties);
			self::forget($e['structure']);

			foreach(['hasVat', 'vatChargeability'] as $property) {

				if(array_key_exists($property, $values) === FALSE) {
					continue;
				}

				$fw = new \FailWatch();

				$eConfigurationHistory = new ConfigurationHistory([
					'structure' => $e['structure'],
					'field' => $property,
					'value' => [$property => $values[$property]],
				]);

				$eConfigurationHistory->build(['effectiveAt'], ['effectiveAt' => POST($property.'EffectiveAt')]);

				$fw->validate();

				// Un premier choix à venir laisserait la période d'avant sans valeur : l'historique la reçoit du réglage du
				// jour, depuis la création de la structure, pour que chaque date antérieure se lise
				if(self::isFuture($eConfigurationHistory['effectiveAt'])) {
					ConfigurationHistoryLib::putOrigin($e, [$property]);
				}

				// Un changement daté sur un choix de l'historique ou avant lui l'écrase, et écrase ceux d'après : l'écran
				// les a montrés, et le build() de la configuration a exigé de le confirmer. La ligne de configuration
				// écrite au-dessus tient le verrou sous lequel l'historique s'écrit (ConfigurationHistoryLib::put())
				ConfigurationHistoryLib::overwriteReplaced($e['structure'], $property, $eConfigurationHistory['effectiveAt']);

				ConfigurationHistoryLib::put($eConfigurationHistory);

			}

		Configuration::model()->commit();

		// Le message attend l'écriture validée : déposé dans une transaction encore ouverte, il annoncerait un
		// changement que l'appelant peut annuler. La tâche de la nuit n'a pas de session où le déposer
		if(
			$becomesVatLiableAt !== NULL and
			Configuration::model()->inTransaction() === FALSE and
			\Route::getRequestedWith() !== 'cli'
		) {

			$products = \product\ProductLib::countActiveByStructure($e['structure']);

			if($products > 0) {
				\session\SessionLib::set(self::HAS_VAT_ENABLED, [
					'structure' => $e['structure']['id'],
					'products' => $products,
					'effectiveAt' => ($becomesVatLiableAt === \Clock::date()) ? NULL : $becomesVatLiableAt,
				]);
			}

		}

	}

	private static function isFuture(mixed $date): bool {
		return (is_string($date) and \util\DateLib::isValid($date) and $date > \Clock::date());
	}

	/**
	 * La date à laquelle la structure devient redevable par cette écriture : aujourd'hui quand le réglage passe de
	 * « non redevable » à « redevable », la date d'effet d'un passage programmé qui part de « non redevable » à cette
	 * date, NULL sinon.
	 *
	 * @param array $values Les valeurs que l'historique reçoit, par réglage
	 */
	private static function getBecomesVatLiableAt(Configuration $e, array $properties, array $values): ?string {

		if(self::becomesVatLiable($e, $properties)) {
			return \Clock::date();
		}

		$effectiveAt = POST('hasVatEffectiveAt');

		if(
			($values['hasVat'] ?? NULL) === TRUE and
			self::isFuture($effectiveAt) and
			self::getValueByDate($e['structure'], 'hasVat', $e['hasVatOld'], $effectiveAt) === FALSE
		) {
			return $effectiveAt;
		}

		return NULL;

	}

	/**
	 * Aligne chaque nuit le réglage de redevabilité et d'exigibilité sur le choix de l'historique en vigueur ce jour : un
	 * changement programmé ne s'écrit que dans l'historique (update()). Sans date postée, update() n'inscrit rien dans
	 * l'historique. Une structure dont l'historique ne commence qu'après aujourd'hui garde son réglage. Une nuit
	 * manquée se rattrape la suivante, la comparaison ne dépendant pas de la date d'effet.
	 *
	 * @return list<int> Les structures dont le réglage a changé
	 */
	public static function synchronizeHistory(): array {

		// Balayage de la table entière, une fois par nuit : chaque structure est concernée, et l'index (structure, field) ne
		// sert pas un filtre sur le seul réglage. La table compte quelques lignes par structure qui a répondu
		$cConfigurationHistory = ConfigurationHistory::model()
			->select(['structure', 'field', 'value'])
			->whereField('IN', ['hasVat', 'vatChargeability'])
			->whereOverwrittenBy(NULL)
			->whereEffectiveAt('<=', \Clock::date())
			->sort(['effectiveAt' => SORT_DESC])
			->getCollection();

		// Le plus récent par structure et par réglage, l'historique se lisant du plus récent au plus ancien. Un « non
		// renseigné » compte comme le plus récent : un ??= le sauterait et reprendrait le choix d'avant lui
		$values = [];

		foreach($cConfigurationHistory as $eConfigurationHistory) {

			$structureId = $eConfigurationHistory['structure']['id'];
			$field = $eConfigurationHistory['field'];

			if(array_key_exists($field, $values[$structureId] ?? []) === FALSE) {
				$values[$structureId][$field] = $eConfigurationHistory['value'][$field];
			}

		}

		// Un « non renseigné » de l'historique borne une période d'exercice (createForPeriod() de l'historique) : il
		// ne rouvre pas la question à laquelle le réglage répond
		$values = array_map(fn(array $fields) => array_filter($fields, fn(mixed $value) => $value !== NULL), $values);

		if($values === []) {
			return [];
		}

		$cConfiguration = Configuration::model()
			->select(Configuration::getSelection())
			->whereStructure('IN', array_keys($values))
			->getCollection();

		$changed = [];

		foreach($cConfiguration as $eConfiguration) {

			$properties = [];

			foreach($values[$eConfiguration['structure']['id']] as $property => $value) {

				if($eConfiguration[$property] !== $value) {
					$eConfiguration[$property.'Old'] = $eConfiguration[$property];
					$eConfiguration[$property] = $value;
					$properties[] = $property;
				}

			}

			if($properties !== []) {
				self::update($eConfiguration, $properties);
				$changed[] = $eConfiguration['structure']['id'];
			}

		}

		return $changed;

	}

	/**
	 * Les ventes prennent le taux de chaque produit dès que la structure devient redevable, alors que ce taux a pu être
	 * saisi sans y prêter attention. Une redevabilité non renseignée vaut déjà redevable : seul le passage depuis « non
	 * redevable » change les taux appliqués.
	 */
	public static function becomesVatLiable(Configuration $e, array $properties): bool {

		return (
			in_array('hasVat', $properties) and
			$e['hasVatOld'] === FALSE and
			$e['hasVat'] === TRUE
		);

	}

	/**
	 * La structure affichée vient de devenir redevable de la TVA, ou de programmer son passage : le gabarit le montre
	 * une fois, quel que soit l'écran rechargé sous le panneau qui l'a fait.
	 *
	 * @return array{products: int, effectiveAt: ?string}|array{} La date d'un passage programmé, NULL pour un passage
	 * du jour ; vide sans message
	 */
	public static function pullHasVatEnabled(Structure $eStructure): array {

		if(
			\session\SessionLib::exists(self::HAS_VAT_ENABLED) === FALSE or
			\session\SessionLib::get(self::HAS_VAT_ENABLED)['structure'] !== $eStructure['id']
		) {
			return [];
		}

		$message = \session\SessionLib::get(self::HAS_VAT_ENABLED);
		\session\SessionLib::delete(self::HAS_VAT_ENABLED);

		// Un message déposé avant la mise en production de la date d'effet n'en porte pas
		return [
			'products' => $message['products'],
			'effectiveAt' => $message['effectiveAt'] ?? NULL,
		];

	}

	public static function updateHasVatForPeriod(Configuration $e, string $startDate, string $endDate): void {

		$isCurrent = (
			$startDate <= \Clock::date() and
			$endDate >= \Clock::date()
		);

		Configuration::model()->beginTransaction();

			ConfigurationHistoryLib::createForPeriod($e['structure'], 'hasVat', $e['hasVat'], $startDate, $isCurrent ? NULL : $endDate);

			if(
				$isCurrent and
				$e['hasVatOld'] === NULL
			) {
				self::update($e, ['hasVat']);
			}

		Configuration::model()->commit();

	}

	public static function updateProperty(\structure\Structure $eStructure, string $property, mixed $value): void {
		self::updateProperties($eStructure, [$property => $value]);
	}

	/**
	 * Écrit des valeurs connues d'avance dans la ligne d'une structure, sans `build()` : réservé aux
	 * scripts qui posent une configuration recopiée ou calculée (démonstration, ferme école, duplication).
	 */
	public static function updateProperties(\structure\Structure $eStructure, array $values): void {

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update($values);

		self::forget($eStructure);

	}

}
?>
