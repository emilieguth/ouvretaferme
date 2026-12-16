<?php
namespace structure;

class ProducerSurveyLib extends ProducerSurveyCrud {

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['network', 'accounting', 'training', 'funding'];
	}

	public static function getByUser(\user\User $eUser): ProducerSurvey {

		return ProducerSurvey::model()
			->select(ProducerSurvey::getSelection())
			->whereUser($eUser)
			->get();

	}

	// Le questionnaire se pose au premier passage du producteur sur l'accueil, qui l'ouvre alors en
	// fenêtre : sa ligne existe dès ce moment, pour que la fenêtre ne s'ouvre qu'une fois. Le lien
	// d'une note y mène aussi, et peut précéder ce premier passage
	public static function getOrCreateByUser(\user\User $eUser): ProducerSurvey {

		$eProducerSurvey = self::getByUser($eUser);

		if($eProducerSurvey->notEmpty()) {
			$eProducerSurvey['isNew'] = FALSE;
			return $eProducerSurvey;
		}

		$eProducerSurvey = new ProducerSurvey([
			'user' => $eUser,
			'answeredAt' => NULL,
		]);

		try {
			self::create($eProducerSurvey);
		} catch(\DuplicateException) {
			// Deux onglets ouverts ensemble : le second trouve la ligne posée par le premier, qui a ouvert la fenêtre
			$eProducerSurvey = self::getByUser($eUser);
			$eProducerSurvey['isNew'] = FALSE;
			return $eProducerSurvey;
		}

		$eProducerSurvey['isNew'] = TRUE;

		return $eProducerSurvey;

	}

	public static function countAnswered(): int {

		return ProducerSurvey::model()
			->whereAnsweredAt('!=', NULL)
			->count();

	}

	/**
	 * Les réponses reçues, chacune portant la ferme principale de son auteur : le questionnaire est rempli
	 * par une personne, alors que le signe de qualité et le département sont ceux d'une ferme.
	 * Un critère à NULL ne filtre rien. L'adhésion à l'association est celle de la ferme principale : elle
	 * se filtre après la requête, une fois cette ferme trouvée, et un utilisateur sans ferme n'est pas adhérent.
	 */
	public static function getAnswered(?bool $network = NULL, ?string $accounting = NULL, ?bool $membership = NULL): \Collection {

		$cProducerSurvey = ProducerSurvey::model()
			->select(ProducerSurvey::getSelection() + [
				'user' => ['firstName', 'lastName', 'email']
			])
			->whereAnsweredAt('!=', NULL)
			->whereNetwork($network, if: $network !== NULL)
			->whereAccounting($accounting, if: $accounting !== NULL)
			->sort(['answeredAt' => SORT_DESC])
			->getCollection();

		$cStructureMain = self::getMainStructureByUsers($cProducerSurvey->getColumnCollection('user')->getIds());

		foreach($cProducerSurvey as $eProducerSurvey) {

			$userId = $eProducerSurvey['user']['id'];

			$eStructure = $cStructureMain->offsetExists($userId) ? $cStructureMain[$userId] : new Structure();

			$eProducerSurvey['eStructure'] = $eStructure;

			// Le statut bio dit « unknown » quand la ferme ne l'a pas renseigné, « missing » quand l'utilisateur n'a pas de ferme
			if($eStructure->empty()) {
				$eProducerSurvey['organic'] = 'missing';
				$eProducerSurvey['qualities'] = [];
			} else {
				$eProducerSurvey['organic'] = $eStructure['organic'] ?? 'unknown';
				$eProducerSurvey['qualities'] = array_values(array_filter(
					Structure::model()->getPropertySet('qualities'),
					fn(int $quality) => ($eStructure['qualities'] !== NULL and $eStructure['qualities']->value($quality))
				));
			}

		}

		if($membership !== NULL) {
			$cProducerSurvey = $cProducerSurvey->find(fn(ProducerSurvey $eProducerSurvey) => ($eProducerSurvey['eStructure']->notEmpty() and $eProducerSurvey['eStructure']['membership'] === TRUE) === $membership);
		}

		return $cProducerSurvey;

	}

	/**
	 * La ferme principale de chaque utilisateur, indexée par utilisateur : une ferme installée passe devant
	 * une ferme de test ou d'apprenant, puis vient la plus récemment visitée, puis la plus ancienne.
	 * Un utilisateur sans ferme de production active n'a pas d'entrée.
	 */
	public static function getMainStructureByUsers(array $users): \Collection {

		$cStructureMain = new \Collection();

		if($users === []) {
			return $cStructureMain;
		}

		$cMember = Member::model()
			->select(['user', 'structure'])
			->join(Structure::model(), 'm1.structure = m2.id')
			->where('m1.user', 'IN', $users)
			->where('m1.status', Member::IN)
			->where('m2.type', Structure::PRODUCER)
			->where('m2.status', Structure::ACTIVE)
			->where('m2.producerType', 'NOT IN', StructureSetting::PRODUCER_TYPES_COLLECTIVE)
			->sort(new \Sql('m2.producerType = "'.Structure::REAL.'" DESC, m1.visitedAt DESC, m1.id ASC'))
			->getCollection();

		$structureByUser = [];

		foreach($cMember as $eMember) {

			$userId = $eMember['user']['id'];

			if(array_key_exists($userId, $structureByUser) === FALSE) {
				$structureByUser[$userId] = $eMember['structure']['id'];
			}

		}

		if($structureByUser === []) {
			return $cStructureMain;
		}

		$cStructure = Structure::model()
			->select(['id', 'name', 'type', 'logo', 'defaultLogo', 'organic', 'qualities', 'membership', 'legalPostcode'])
			->whereId('IN', array_unique($structureByUser))
			->getCollection(NULL, NULL, 'id');

		$cSystem = System::model()
			->select(['structure', 'placeDepartment'])
			->whereStructure('IN', $cStructure)
			->getCollection(NULL, NULL, 'structure');

		foreach($cStructure as $eStructure) {

			// Le lieu de production fonde le territoire ; le code postal du siège ne vient qu'à défaut
			$placeDepartment = $cSystem->offsetExists($eStructure['id']) ? $cSystem[$eStructure['id']]['placeDepartment'] : NULL;

			$eStructure['department'] = $placeDepartment ?? SchoolLib::getDepartment($eStructure['legalPostcode']);

		}

		foreach($structureByUser as $userId => $structureId) {
			$cStructureMain[$userId] = $cStructure[$structureId];
		}

		return $cStructureMain;

	}

	/**
	 * Les réponses comptées critère par critère, chaque valeur partagée entre les membres du réseau bio et
	 * les autres. Le réseau, le statut bio, la comptabilité, le financement et le département sont exclusifs :
	 * leurs valeurs font le total des réponses. Les formations et les mentions de qualité se cumulent, une
	 * réponse comptant dans chacune de ses valeurs. Chaque valeur porte aussi sa part des répondants (rate)
	 * et la part des membres du réseau bio parmi ceux qui l'ont choisie (memberRate).
	 */
	public static function countByCriterion(\Collection $cProducerSurvey): array {

		$empty = ['member' => 0, 'other' => 0];

		$counts = [
			'network' => array_fill_keys(['member', 'other'], $empty),
			'organic' => array_fill_keys([Structure::YES, Structure::CONVERSION, Structure::NO, 'unknown', 'missing'], $empty),
			'quality' => array_fill_keys(Structure::model()->getPropertySet('qualities'), $empty),
			'accounting' => array_fill_keys(ProducerSurvey::model()->getPropertyEnum('accounting'), $empty),
			'funding' => array_fill_keys([ProducerSurvey::VIVEA, ProducerSurvey::PERSONAL, 'both', 'none'], $empty),
			'training' => array_fill_keys([...ProducerSurvey::model()->getPropertySet('training'), 'none'], $empty),
			'department' => [],
		];

		foreach($cProducerSurvey as $eProducerSurvey) {

			$network = $eProducerSurvey['network'] ? 'member' : 'other';
			$eStructure = $eProducerSurvey['eStructure'];

			$counts['network'][$network][$network]++;
			$counts['organic'][$eProducerSurvey['organic']][$network]++;
			$counts['accounting'][$eProducerSurvey['accounting']][$network]++;

			foreach($eProducerSurvey['qualities'] as $quality) {
				$counts['quality'][$quality][$network]++;
			}

			$funding = self::getSetValues($eProducerSurvey['funding'], 'funding');
			$counts['funding'][match(count($funding)) { 0 => 'none', 1 => $funding[0], 2 => 'both' }][$network]++;

			foreach(self::getSetValues($eProducerSurvey['training'], 'training') ?: ['none'] as $training) {
				$counts['training'][$training][$network]++;
			}

			$department = $eStructure->empty() ? 'missing' : ($eStructure['department'] ?? 'unknown');

			$counts['department'][$department] ??= $empty;
			$counts['department'][$department][$network]++;

		}

		uasort($counts['department'], fn(array $a, array $b) => array_sum($b) <=> array_sum($a));

		// Une mention que personne n'a ne dit rien, alors que le statut bio garde toutes ses valeurs pour faire son total
		$counts['quality'] = array_filter($counts['quality'], fn(array $count) => array_sum($count) > 0);

		$respondents = $cProducerSurvey->count();

		foreach($counts as $criterion => $values) {

			$counts[$criterion] = array_map(function(array $count) use($respondents) {

				$total = $count['member'] + $count['other'];

				return $count + [
					'total' => $total,
					'rate' => ($respondents > 0) ? 100 * $total / $respondents : NULL,
					'memberRate' => ($total > 0) ? 100 * $count['member'] / $total : NULL,
				];

			}, $values);

		}

		return $counts;

	}

	private static function getSetValues(?\Set $set, string $property): array {

		return array_values(array_filter(
			ProducerSurvey::model()->getPropertySet($property),
			fn(int $value) => ($set !== NULL and $set->value($value))
		));

	}

	public static function update(ProducerSurvey $e, array $properties): void {

		$e['answeredAt'] = \Clock::datetime();
		$properties[] = 'answeredAt';

		parent::update($e, $properties);

	}

}
?>
