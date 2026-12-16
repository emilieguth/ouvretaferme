<?php
namespace proof;

/**
 * Ce qui s'est passé sur un justificatif, pour l'historique de sa fiche : son arrivée, sa lecture, ses
 * rapprochements, les écritures et la vente qu'il a fait naître, la corbeille, les « Garder les deux » et l'effacement de
 * son fichier. Le journal des actions (`securing\Log`) et les écarts de doublon
 * (`Distinct`) se lisent par le justificatif, les écritures qu'aucune trace ne raconte par leurs groupes
 * (`ProofLib::fillOperationGroups()`), le reste vient de ce que la fiche a déjà chargé.
 *
 * « Écarté » et « Remis à rapprocher » n'y entrent pas (décidé le 2026-11-28), les corrections de valeur non plus
 * (décidé le 2026-11-29).
 */
class HistoryLib {

	// L'écart entre deux rapprochements qu'une ligne réunit
	const GROUP_SECONDS = 60;

	/**
	 * Les lignes de l'historique, de la plus récente à la plus ancienne. Chacune porte son type, sa date, son
	 * auteur (vide sans `$withAuthor`, ou quand personne ne l'a fait), son canal et ce que la trace a gardé.
	 */
	public static function getByProof(Proof $eProof, bool $withAuthor): array {

		$eProof->expects(['createdAt', 'reading', 'readAt', 'email', 'invoicing', 'cOperationGroup', 'eSaleDocument']);

		$cLog = \securing\LogLib::getByProof($eProof, $withAuthor);
		$cDistinct = DistinctLib::getByProof($eProof, $withAuthor);

		$row = fn(string $type, string $date, \user\User $eUser = new \user\User(), array $data = [], string $channel = \securing\Log::WEB): array => [
			'type' => $type,
			'date' => $date,
			'user' => $eUser,
			'channel' => $channel,
			'data' => $data,
			'count' => 1,
		];

		$rows = [];

		// Le groupe d'écritures né du justificatif porte aussi son rapprochement (`proof\OperationLib::create()`) : la
		// ligne des écritures le dit déjà
		$hashesWritten = [];

		foreach($cLog as $eLog) {
			if($eLog['event'] === \securing\LogSetting::EVENT_PROOF_WRITE) {
				$hashesWritten[] = $eLog['data']['operationGroup']['hash'];
			}
		}

		$created = FALSE;

		foreach($cLog as $eLog) {

			$eUser = $withAuthor ? $eLog['doneBy'] : new \user\User();
			$data = $eLog['data'];

			$type = match($eLog['event']) {
				\securing\LogSetting::EVENT_PROOF_CREATE => 'create',
				\securing\LogSetting::EVENT_PROOF_ATTACH => 'attach',
				\securing\LogSetting::EVENT_PROOF_DETACH => 'detach',
				\securing\LogSetting::EVENT_PROOF_TRASH => 'trash',
				\securing\LogSetting::EVENT_PROOF_UNTRASH => 'untrash',
				\securing\LogSetting::EVENT_PROOF_ERASE => 'erase',
				\securing\LogSetting::EVENT_PROOF_WRITE => 'write',
				default => NULL,
			};

			if($type === NULL) {
				continue;
			}

			if(
				$type === 'attach' and
				$data['target'] === 'operationGroup' and
				in_array($data['operationGroup']['hash'], $hashesWritten, TRUE)
			) {
				continue;
			}

			// Reçu par e-mail, le justificatif arrive par la ligne de l'e-mail
			if($type === 'create') {

				if($eProof['email']->notEmpty()) {
					continue;
				}

				$created = TRUE;

			}

			$rows[] = $row($type, $eLog['doneAt'], $eUser, $data, $eLog['channel']);

			// Les écritures créées mènent à leur groupe du livre journal, dans l'exercice de leur date
			if($type === 'write') {
				$rows[array_key_last($rows)]['eFinancialYear'] = ProofLib::getFinancialYear($data['operationGroup']['date'] ?? NULL);
			}

		}

		foreach(self::getWritten($eProof, $cLog, $hashesWritten, $withAuthor) as $written) {

			$rows[] = $row('write', $written['createdAt'], $written['user'], [
				'operationGroup' => ['hash' => $written['hash']],
				'nOperation' => $written['nOperation'],
			]);

			$rows[array_key_last($rows)]['eFinancialYear'] = $eProof['cOperationGroup'][$written['hash']]['eFinancialYear'];

		}

		// Déposé avant que le journal n'existe (le 2026-10-07), le justificatif garde sa date, sans auteur
		if($eProof['email']->notEmpty()) {
			$rows[] = $row('email', $eProof['email']['createdAt']);
		} else if($created === FALSE) {
			$rows[] = $row('create', $eProof['createdAt']);
		}

		if($eProof['readAt'] !== NULL and in_array($eProof['reading'], [Proof::READ, Proof::UNREADABLE], TRUE)) {
			$rows[] = $row(match($eProof['reading']) {
				Proof::READ => 'read',
				Proof::UNREADABLE => 'unreadable',
			}, $eProof['readAt']);
		}

		if($eProof['invoicing']->notEmpty()) {
			$rows[] = $row('invoicing', $eProof['invoicing']['createdAt']);
		}

		// La vente créée depuis le justificatif se lit sur son document de l'import (`ProofLib::fillSales()`)
		if($eProof['eSaleDocument']->notEmpty()) {
			$rows[] = $row('sale', $eProof['eSaleDocument']['createdAt'], $withAuthor ? $eProof['eSaleDocument']['createdBy'] : new \user\User());
		}

		foreach($cDistinct as $eDistinct) {

			$type = match($eDistinct['source']) {
				Distinct::PROOF => $eDistinct['other']->is($eProof) ? 'distinctDuplicate' : 'distinctOriginal',
				Distinct::INVOICING => 'distinctInvoicing',
			};

			$rows[] = $row($type, $eDistinct['createdAt'], $withAuthor ? $eDistinct['createdBy'] : new \user\User());

		}

		// La plus récente en tête, et à date égale la dernière écrite
		$position = 0;

		foreach($rows as $key => $value) {
			$rows[$key]['position'] = $position++;
		}

		usort($rows, fn(array $a, array $b) => [$b['date'], $b['position']] <=> [$a['date'], $a['position']]);

		return self::group($rows);

	}

	/**
	 * Les écritures que le justificatif porte (`ProofLib::fillOperationGroups()`) sans qu'une trace « proof-write » les
	 * raconte : créées depuis l'opération bancaire, la ligne de caisse ou un autre écran, elles ne laissent rien au
	 * journal du justificatif. Leur date est celle de leur création, lue sur les écritures, même antérieure au
	 * rapprochement qui y mène (décidé le 2026-11-29). N'en sont pas nées :
	 * - un groupe rejoint par un rapprochement aux écritures (sa trace dit déjà « Rapproché des écritures ») ;
	 * - des écritures créées avant le dépôt : elles ne doivent rien au justificatif.
	 */
	private static function getWritten(Proof $eProof, \Collection $cLog, array $hashesWritten, bool $withAuthor): array {

		$hashesAttached = [];

		foreach($cLog as $eLog) {
			if(
				$eLog['event'] === \securing\LogSetting::EVENT_PROOF_ATTACH and
				$eLog['data']['target'] === 'operationGroup'
			) {
				$hashesAttached[] = $eLog['data']['operationGroup']['hash'];
			}
		}

		$hashes = array_values(array_diff($eProof['cOperationGroup']->getKeys(), $hashesWritten, $hashesAttached));

		if($hashes === []) {
			return [];
		}

		// Une ligne par groupe et par auteur, qui n'est qu'une d'ordinaire : celui des premières écritures signe la ligne
		$cOperation = \journal\Operation::model()
			->select([
				'hash',
				'createdAt' => new \Sql('MIN(m1.createdAt)'),
				'nOperation' => new \Sql('COUNT(*)', 'int'),
				'createdBy',
			])
			->whereHash('IN', $hashes)
			->group(['hash', 'createdBy'])
			->getCollection();

		$cUser = $withAuthor ? self::getAuthors($cLog, $cOperation) : new \Collection();

		$written = [];

		foreach($cOperation as $eOperation) {

			$hash = $eOperation['hash'];
			// Une écriture importée ou créée par une tâche n'a pas d'auteur
			$user = ($eOperation['createdBy']->notEmpty() and $cUser->offsetExists($eOperation['createdBy']['id'])) ? $cUser[$eOperation['createdBy']['id']] : new \user\User();

			if(isset($written[$hash]) === FALSE) {
				$written[$hash] = ['hash' => $hash, 'createdAt' => $eOperation['createdAt'], 'nOperation' => 0, 'user' => $user];
			} else if($eOperation['createdAt'] < $written[$hash]['createdAt']) {
				$written[$hash]['createdAt'] = $eOperation['createdAt'];
				$written[$hash]['user'] = $user;
			}

			$written[$hash]['nOperation'] += $eOperation['nOperation'];

		}

		return array_values(array_filter($written, fn(array $value) => $value['createdAt'] >= $eProof['createdAt']));

	}

	/**
	 * Les auteurs des écritures, par leur nom : celui qui a rapproché ou déposé le justificatif est souvent celui qui
	 * les a créées, et le journal l'a déjà lu.
	 */
	private static function getAuthors(\Collection $cLog, \Collection $cOperation): \Collection {

		$cUser = new \Collection();

		foreach($cLog as $eLog) {
			if($eLog['doneBy']->notEmpty()) {
				$cUser[$eLog['doneBy']['id']] = $eLog['doneBy'];
			}
		}

		$missing = [];

		foreach($cOperation as $eOperation) {
			if($eOperation['createdBy']->notEmpty() and $cUser->offsetExists($eOperation['createdBy']['id']) === FALSE) {
				$missing[] = $eOperation['createdBy']['id'];
			}
		}

		if($missing !== []) {
			$cUser->mergeCollection(\user\User::model()
				->select(['id', 'firstName', 'lastName'])
				->whereId('IN', array_values(array_unique($missing)))
				->getCollection(index: 'id'), reindex: FALSE);
		}

		return $cUser;

	}

	/**
	 * Les rapprochements d'une même cible faits par la même personne à moins d'une minute l'un de l'autre tiennent
	 * sur une ligne, qui les compte et prend la date du premier : un échéancier rapproche ses opérations d'un trait.
	 */
	private static function group(array $rows): array {

		$grouped = [];

		foreach($rows as $row) {

			$last = array_key_last($grouped);

			if(
				$last !== NULL and
				$row['type'] === 'attach' and
				$grouped[$last]['type'] === 'attach' and
				$grouped[$last]['data']['target'] === $row['data']['target'] and
				// Sans auteur lu, deux personnes à moins d'une minute tiennent sur la même ligne : le compte reste celui des
				// rapprochements, seul le nom manque
				$grouped[$last]['user']->is($row['user']) and
				strtotime($grouped[$last]['date']) - strtotime($row['date']) <= self::GROUP_SECONDS
			) {
				$grouped[$last]['count']++;
				$grouped[$last]['date'] = $row['date'];
				continue;
			}

			$grouped[] = $row;

		}

		return $grouped;

	}

}
?>
