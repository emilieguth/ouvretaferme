<?php
namespace company;

/**
 * Le journal des e-mails reçus sur les adresses de dépôt des justificatifs, avec leur expéditeur et leur note de
 * spam : chaque e-mail que la réception écarte sans écrire de ligne dans une structure, avec son motif, et ceux qu'elle
 * accepte. Il vit en base commune, parce qu'une adresse inconnue n'a pas de structure et qu'une structure qui refuse
 * les dépôts ne s'ouvre pas.
 */
class ProofEmailHistoryLib extends ProofEmailHistoryCrud {

	/* L'adresse d'un expéditeur tiers ne se garde que le temps de répondre à une réclamation et de voir où tombent les
	 * notes de spam des vrais envois */
	const int MONTHS = 3;
	const int CLEAN_BATCH = 1000;

	/* Un tiers fait écrire une ligne écartée par e-mail envoyé au domaine : au-delà, la journée n'en garde plus, et la
	 * purge en retire plus qu'il ne peut en entrer */
	const int REFUSED_PER_DAY = 500;

	const PER_PAGE = 100;
	const ACCEPTED = 'accepted';

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['recipient', 'fromEmail', 'spamScore', 'reason', 'messageKey'];
	}

	/**
	 * Une trace par e-mail et par adresse de dépôt : un rejeu de Brevo retrouve la sienne et n'écrit rien. Deux appels
	 * qui se croisent peuvent en laisser deux, sans effet sur ce que l'écran en dit. La structure et l'adresse de dépôt
	 * viennent de la réception sur `$e`, le reste passe par `build()` depuis `$input`.
	 */
	public static function trace(ProofEmailHistory $e, array $input): void {

		// Coupées à ce que la table accepte avant `build()` : une valeur trop longue d'un tiers ne fait pas perdre la trace
		foreach(['recipient', 'fromEmail'] as $property) {
			if($input[$property] !== NULL) {
				$input[$property] = mb_substr(mb_scrub($input[$property], 'UTF-8'), 0, ProofEmailHistory::model()->getPropertyRange($property)[1]);
			}
		}

		if($input['spamScore'] !== NULL) {
			[$min, $max] = ProofEmailHistory::model()->getPropertyRange('spamScore');
			$input['spamScore'] = round(min(max($input['spamScore'], $min), $max), 2);
		}

		$fw = new \FailWatch();

		$e->build(self::getPropertiesCreate(), $input, new \PropertyList('create'));

		$fw->validate();

		if(
			$e['reason'] !== NULL and
			self::countRefusedToday() >= self::REFUSED_PER_DAY
		) {
			return;
		}

		$exists = ProofEmailHistory::model()
			->whereMessageKey($e['messageKey'])
			->whereProofAddress($e['proofAddress']->empty() ? NULL : $e['proofAddress'])
			->exists();

		if($exists) {
			return;
		}

		// L'heure du `\Clock`, comme la ligne de l'e-mail, et non le `NOW()` du serveur SQL : le plafond du jour la lit
		$e['createdAt'] = \Clock::datetime();

		self::create($e);

	}

	public static function countRefusedToday(): int {

		return ProofEmailHistory::model()
			->where('reason IS NOT NULL')
			->whereCreatedAt('>=', \Clock::date().' 00:00:00')
			->count();

	}

	/**
	 * Retire les lignes de plus de trois mois, par lots : la passe horaire du registre l'appelle, et rattrape un retard
	 * au fil des heures.
	 */
	public static function clean(): void {

		$cProofEmailHistory = ProofEmailHistory::model()
			->select(['id'])
			->whereCreatedAt('<', \Clock::now()->modify('-'.self::MONTHS.' months')->format('Y-m-d H:i:s'))
			->getCollection(0, self::CLEAN_BATCH);

		foreach($cProofEmailHistory as $eProofEmailHistory) {
			self::delete($eProofEmailHistory);
		}

	}

	private static function applySearch(\Search $search, array $propertiesExclude = []): ProofEmailHistoryModel {

		$filters = $search->getFiltered($propertiesExclude);

		$mProofEmailHistory = ProofEmailHistory::model();

		if(isset($filters['id'])) {
			$mProofEmailHistory->whereStructure($filters['id']);
		}

		if(isset($filters['reason'])) {
			$mProofEmailHistory->whereReason(($filters['reason'] === self::ACCEPTED) ? NULL : $filters['reason']);
		}

		return $mProofEmailHistory;

	}

	/**
	 * Une page de la liste, les derniers reçus en tête ; les acceptés, la note la plus haute en tête, pour voir ce qui
	 * passe juste sous le seuil.
	 */
	public static function getForAdmin(\Search $search, int $page): \Collection {

		$sort = ($search->get('reason') === self::ACCEPTED) ?
			['spamScore' => SORT_DESC, 'id' => SORT_DESC] :
			['id' => SORT_DESC];

		return self::applySearch($search)
			->select(ProofEmailHistory::getSelection() + [
				'structure' => ['name'],
			])
			->sort($sort)
			->getCollection($page * self::PER_PAGE, self::PER_PAGE);

	}

	/**
	 * Le nombre de chaque motif sur la structure cherchée, pour les options du filtre, et le total de la
	 * recherche entière.
	 */
	public static function countForAdmin(\Search $search): array {

		$counts = array_fill_keys(self::getReasons(), 0);

		$cProofEmailHistory = self::applySearch($search, ['reason'])
			->select([
				'reason',
				'count' => new \Sql('COUNT(*)', 'int'),
			])
			->group('reason')
			->getCollection();

		foreach($cProofEmailHistory as $eProofEmailHistory) {
			$counts[$eProofEmailHistory['reason'] ?? self::ACCEPTED] = $eProofEmailHistory['count'];
		}

		return [
			'reasons' => $counts,
			'total' => $search->isFiltered('reason') ? $counts[$search->get('reason')] : array_sum($counts),
		];

	}

	public static function getReasons(): array {
		return [self::ACCEPTED, ProofEmailHistory::SPAM, ProofEmailHistory::UNKNOWN_ADDRESS, ProofEmailHistory::NO_RECIPIENT, ProofEmailHistory::CLOSED, ProofEmailHistory::NO_SENDER];
	}

}
?>
