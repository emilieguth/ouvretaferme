<?php
namespace network;

/**
 * Les fermes qu'un réseau suit, rattachées ou non à une structure sur Ouvretaferme. Une fiche n'est jamais
 * supprimée : elle passe à INACTIVE quand la ferme quitte le réseau.
 */
class ProducerLib extends ProducerCrud {

	// Les fermes que montre le champ « Ferme », un nombre fixe : la liste ne défile pas, la ligne grise compte le reste.
	const int AUTOCOMPLETE_LIMIT = 3;

	/**
	 * Une ferme qui se rattache à un réseau y a sa fiche, au seul nom de sa structure, et la personne qui la
	 * rattache y est liée. Appelée après l'écriture du rattachement et dans sa transaction
	 * (`\structure\AffiliationLib::create()`). Une fiche ancienne revient ; le nom d'une fiche existante, que le
	 * réseau a pu corriger, reste le sien.
	 */
	public static function synchronizeAffiliation(\structure\Affiliation $eAffiliation): void {

		$eAffiliation->expects(['user', 'structureProducer', 'structureCommunity' => ['type', 'communityType']]);

		$eStructure = $eAffiliation['structureCommunity'];

		if($eStructure->isNetwork() === FALSE) {
			return;
		}

		$eProducer = self::getByStructureProducer($eStructure, $eAffiliation['structureProducer']);

		if($eProducer->empty()) {

			try {

				self::create(new Producer([
					'community' => $eStructure,
					'name' => \structure\StructureLib::getById($eAffiliation['structureProducer'], ['name'])['name'],
					'structureProducer' => $eAffiliation['structureProducer'],
					'status' => Producer::ACTIVE
				]));

			} catch(\DuplicateException) {
			}

			// Relue : un second associé qui rattache la même ferme dans le même temps l'a peut-être créée avant.
			$eProducer = self::getByStructureProducer($eStructure, $eAffiliation['structureProducer']);

		}

		if($eProducer['status'] !== Producer::ACTIVE) {

			$eProducer['status'] = Producer::ACTIVE;

			self::update($eProducer, ['status']);

		}

		$ePerson = PersonLib::getByUser($eStructure, $eAffiliation['user']);

		if($ePerson->empty()) {
			return;
		}

		// Le lien survit au rattachement que son auteur perd en quittant la ferme ou le réseau : celui qu'il refait le retrouve.
		try {

			ProducerPersonLib::create(new ProducerPerson([
				'person' => $ePerson,
				'producer' => $eProducer
			]));

		} catch(\DuplicateException) {
		}

	}

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['name', 'postcode', 'country'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['name', 'postcode', 'country'];
	}

	/**
	 * Une fiche relue dans le réseau de l'adresse : un identifiant d'un autre réseau rend une fiche vide.
	 */
	public static function getByIdForCommunity(\structure\Structure $eStructure, ?int $id): Producer {

		if($id === NULL) {
			return new Producer();
		}

		$eProducer = Producer::model()
			->select(Producer::getSelection() + [
				'country' => ['name'],
				'createdBy' => ['firstName', 'lastName']
			])
			->whereId($id)
			->whereCommunity($eStructure)
			->get();

		if($eProducer->notEmpty()) {
			self::fillLinked($eStructure, new \Collection([$eProducer['id'] => $eProducer]));
		}

		return $eProducer;

	}

	/**
	 * Les fermes d'un réseau dans un état, par nom, chacune avec ses personnes et son rattachement.
	 */
	public static function getByCommunity(\structure\Structure $eStructure, string $status): \Collection {

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereCommunity($eStructure)
			->whereStatus($status)
			->getCollection(index: 'id');

		self::fillLinked($eStructure, $cProducer);
		self::fillPersons($eStructure, $cProducer);

		// Après `fillLinked()`, qui donne à une ferme rattachée le nom de sa structure.
		$cProducer->sort(['name' => SORT_ASC]);

		return $cProducer;

	}

	public static function countByCommunity(\structure\Structure $eStructure): array {

		$cProducer = Producer::model()
			->select([
				'status',
				'count' => new \Sql('COUNT(*)', 'int')
			])
			->whereCommunity($eStructure)
			->group('status')
			->getCollection(index: 'status');

		return [
			Producer::ACTIVE => $cProducer[Producer::ACTIVE]['count'] ?? 0,
			Producer::INACTIVE => $cProducer[Producer::INACTIVE]['count'] ?? 0
		];

	}

	/**
	 * Une ferme rattachée au réseau par un rattachement qui vaut encore (`linked`) prend le nom, le code postal et le pays
	 * de sa structure, que l'équipe du réseau n'écrit pas et que la fiche ne recopie pas. Le rattachement se lit par
	 * `\structure\AffiliationLib::getByCommunity()`, jamais par `structureProducer` seul, que la fiche garde quand le
	 * rattachement tombe.
	 */
	public static function fillLinked(\structure\Structure $eStructure, \Collection $cProducer): void {

		if($cProducer->empty()) {
			return;
		}

		$cStructureLinked = new \Collection();

		foreach(\structure\AffiliationLib::getByCommunity($eStructure) as $eAffiliation) {
			$cStructureLinked[$eAffiliation['structureProducer']['id']] = $eAffiliation['structureProducer'];
		}

		$cCountry = \user\CountryLib::getAll();

		foreach($cProducer as $eProducer) {

			$eProducer['linked'] = (
				$eProducer['structureProducer']->notEmpty() and
				$cStructureLinked->offsetExists($eProducer['structureProducer']['id'])
			);

			if($eProducer['linked']) {

				$eStructureLinked = $cStructureLinked[$eProducer['structureProducer']['id']];

				$eProducer['name'] = $eStructureLinked['name'];
				$eProducer['postcode'] = $eStructureLinked['legalPostcode'];
				$eProducer['country'] = $eStructureLinked['legalCountry']->empty() ? new \user\Country() : $cCountry[$eStructureLinked['legalCountry']['id']];

			}

		}

	}

	/**
	 * Les personnes de chaque ferme (`cPerson`), par nom, chacune avec son adhésion (`PersonLib::fillMember()`). Sous
	 * `$status`, celles de cet état seules : un texte qui nomme les personnes d'une ferme ne nomme pas les anciens.
	 */
	public static function fillPersons(\structure\Structure $eStructure, \Collection $cProducer, ?string $status = NULL): void {

		foreach($cProducer as $eProducer) {
			$eProducer['cPerson'] = new \Collection();
		}

		if($cProducer->empty()) {
			return;
		}

		$cProducerPerson = ProducerPerson::model()
			->select([
				'producer',
				'person' => ['firstName', 'lastName', 'email', 'user', 'status']
			])
			->whereProducer('IN', $cProducer)
			->getCollection()
			// L'état se lit sur la personne jointe : filtré ici, sur les liens de quelques fermes, sans sous-requête.
			->find(fn($eProducerPerson) => ($status === NULL or $eProducerPerson['person']['status'] === $status));

		$cPerson = new \Collection();

		foreach($cProducerPerson as $eProducerPerson) {
			$cPerson[$eProducerPerson['person']['id']] = $eProducerPerson['person'];
		}

		PersonLib::fillMember($eStructure, $cPerson);

		foreach($cProducerPerson as $eProducerPerson) {
			$cProducer[$eProducerPerson['producer']['id']]['cPerson'][$eProducerPerson['person']['id']] = $cPerson[$eProducerPerson['person']['id']];
		}

		foreach($cProducer as $eProducer) {
			$eProducer['cPerson']->sort(fn($e1, $e2) => strcmp($e1->getSortKey(), $e2->getSortKey()));
		}

	}

	/**
	 * La ferme du réseau qui porte le même nom et le même code postal qu'une ferme qu'on crée, avec ses personnes : le
	 * formulaire la nomme sans refuser la création. La colonne compare les noms sans la casse ni les accents.
	 *
	 * Une seule suffit, la plus ancienne des actives, sinon la plus ancienne des anciennes : c'est elle qu'il faut
	 * choisir. Faire revenir une ancienne homonyme d'une active ferait deux fois la même ferme dans le réseau, et une
	 * seconde active n'existe que parce que l'équipe a déjà répondu « Créer quand même ».
	 */
	public static function getDuplicate(Producer $e): Producer {

		$e->expects(['community', 'name', 'postcode']);

		$eProducer = Producer::model()
			->select(Producer::getSelection())
			->whereCommunity($e['community'])
			->whereName($e['name'])
			->wherePostcode($e['postcode'])
			->sort(['status' => SORT_ASC, 'id' => SORT_ASC])
			->get();

		if($eProducer->notEmpty()) {

			$cProducer = new \Collection([$eProducer['id'] => $eProducer]);

			self::fillLinked($e['community'], $cProducer);
			self::fillPersons($e['community'], $cProducer, Person::ACTIVE);

		}

		return $eProducer;

	}

	/**
	 * Une ferme qu'on crée naît active ; liée dans la même transaction à la personne depuis laquelle on la crée
	 * (`ePerson`), quand il y en a une.
	 */
	public static function create(Producer $e): void {

		// La personne vient de la page (`producer.p.php`) : un rattachement crée sa ferme sans elle.
		$e->add(['ePerson' => new Person()]);

		$e['status'] = Producer::ACTIVE;

		Producer::model()->beginTransaction();

			parent::create($e);

			if($e['ePerson']->notEmpty()) {

				ProducerPersonLib::create(new ProducerPerson([
					'person' => $e['ePerson'],
					'producer' => $e
				]));

			}

		Producer::model()->commit();

	}

	/**
	 * « Choisir » une ancienne ferme au formulaire d'une ferme neuve la fait revenir parmi les fermes du réseau, et la
	 * lie à la personne depuis laquelle on l'a choisie. Hors de `update()` et de son `acceptUpdate()`, qui n'écrivent
	 * qu'une ferme active : la page garde ce geste par `acceptRestore()`.
	 */
	public static function restore(Producer $e, Person $ePerson): void {

		Producer::model()->beginTransaction();

			$e['status'] = Producer::ACTIVE;

			parent::update($e, ['status']);

			if($ePerson->notEmpty()) {

				try {

					ProducerPersonLib::create(new ProducerPerson([
						'person' => $ePerson,
						'producer' => $e
					]));

				} catch(\DuplicateException) {
					// Le lien existe déjà, celui d'une fiche qui revient : c'est le résultat voulu
				}

			}

		Producer::model()->commit();

	}

	/**
	 * Les fermes actives du réseau dont le nom contient la saisie, pour l'autocomplétion de « Ferme », chacune avec ses
	 * personnes du réseau. Une ancienne ferme ne se propose pas : elle revient par le formulaire d'une ferme neuve, qui
	 * la nomme. Depuis la fiche d'une personne (`$ePerson`), les fermes qu'elle a déjà non plus.
	 *
	 * Les fermes montrées (`AUTOCOMPLETE_LIMIT`), celle qui porte exactement le nom tapé en tête, puis par nom ;
	 * `others` compte celles qui ne le sont pas, et `exact` dit si une ferme porte ce nom, montrée ou non.
	 *
	 * @return array{cProducer: \Collection, others: int, exact: bool}
	 */
	public static function getForAutocomplete(\structure\Structure $eStructure, string $query, Person $ePerson = new Person()): array {

		$linked = $ePerson->empty() ? [] : ProducerPerson::model()
			->select(['producer'])
			->wherePerson($ePerson)
			->getColumn('producer')
			->getIds();

		$cProducer = Producer::model()
			->select(Producer::getSelection())
			->whereCommunity($eStructure)
			->whereStatus(Producer::ACTIVE)
			->whereId('NOT IN', $linked, if: $linked !== [])
			->getCollection(index: 'id');

		self::fillLinked($eStructure, $cProducer);

		// Après `fillLinked()` : le nom d'une ferme rattachée est celui de sa structure.
		$cProducer = $cProducer->find(fn($eProducer) => ($query === '' or mb_stripos($eProducer['name'], $query) !== FALSE));

		$isExact = fn(Producer $eProducer) => ($query !== '' and mb_strtolower($eProducer['name']) === mb_strtolower($query));

		$cProducer->sort(fn(Producer $e1, Producer $e2) => ($isExact($e2) <=> $isExact($e1)) ?: strcmp($e1['name'], $e2['name']));

		$exact = $cProducer->find($isExact)->notEmpty();
		$others = max(0, $cProducer->count() - self::AUTOCOMPLETE_LIMIT);

		$cProducer->cut(self::AUTOCOMPLETE_LIMIT);

		self::fillPersons($eStructure, $cProducer, Person::ACTIVE);

		return [
			'cProducer' => $cProducer,
			'others' => $others,
			'exact' => $exact
		];

	}

	/**
	 * Une ferme active du réseau, relue dans le réseau : ce qu'un champ « Ferme » posté désigne.
	 */
	public static function getActiveForCommunity(\structure\Structure $eStructure, int $id): Producer {

		return Producer::model()
			->select(['id', 'community', 'status'])
			->whereId($id)
			->whereCommunity($eStructure)
			->whereStatus(Producer::ACTIVE)
			->get();

	}

	private static function getByStructureProducer(\structure\Structure $eStructure, \structure\Structure $eStructureProducer): Producer {

		return Producer::model()
			->select(['id', 'status'])
			->whereCommunity($eStructure)
			->whereStructureProducer($eStructureProducer)
			->option('for-update')
			->get();

	}

	public static function delete(Producer $e): void {

		throw new \UnsupportedException();

	}

}
?>
