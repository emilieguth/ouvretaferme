<?php
namespace hr;

class PresenceLib extends PresenceCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return array_merge(['user'], self::getPropertiesUpdate());
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['from', 'to'];
	}

	public static function create(Presence $e): void {

		$e->expects(['structure', 'user']);

		$e->add([
			'eContract' => new Contract()
		]);

		Presence::model()->beginTransaction();

			parent::create($e);

			if($e['eContract']->notEmpty()) {
				$e['eContract']['presence'] = $e;
				ContractLib::create($e['eContract']);
			}

		Presence::model()->commit();

	}

	/**
	 * Un jour de départ qui avance raccourcit ou efface les absences qu'il laisse dehors, comme la sortie du planning
	 * (décidé le 06/11, `AbsenceLib::prepareOutOfPresence()`). Le départ enregistré se relit sous verrou, et les
	 * absences se bâtissent avant toute écriture : un refus n'écrit rien, et l'appelant le rend par son `FailWatch`.
	 *
	 * Sans l'offre qui ouvre la RH, un départ qui toucherait une absence est refusé, pour la raison qui garde
	 * l'effacement (`isKeptByHr()`). Le contrat ne suit pas la période : `update()` ne l'écrit jamais.
	 */
	public static function update(Presence $e, array $properties): void {

		if(in_array('to', $properties) === FALSE) {
			parent::update($e, $properties);
			return;
		}

		$fw = new \FailWatch();

		Presence::model()->beginTransaction();

			$ePresenceSaved = Presence::model()
				->select(['structure', 'user', 'to'])
				->whereId($e)
				->option('for-update')
				->get();

			// Le premier jour que la période ne couvre plus, s'il était couvert.
			$start = ($e['to'] === NULL) ? NULL : date('Y-m-d', strtotime($e['to'].' + 1 DAY'));

			if(
				$start !== NULL and
				$ePresenceSaved->notEmpty() and
				$ePresenceSaved->isOpenOn($start)
			) {
				[$cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled] = AbsenceLib::prepareOutOfPresence($ePresenceSaved['structure'], $ePresenceSaved['user'], $start, $ePresenceSaved['to']);
			} else {
				[$cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled] = [new \Collection(), new \Collection(), new \Collection()];
			}

			if(
				($cAbsenceKept->notEmpty() or $cAbsenceCanceled->notEmpty()) and
				$ePresenceSaved['structure']->acceptHrOffer() === FALSE
			) {
				Presence::fail('updateHrClosed');
			}

			if($fw->ok()) {

				parent::update($e, $properties);

				AbsenceLib::writeOutOfPresence($cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled);

			}

		Presence::model()->commit();

	}

	/**
	 * La période et le contrat du formulaire s'enregistrent ensemble, et un contrat vide efface celui de la
	 * période. L'API n'écrit que la période, par `update()`, et laisse son contrat tel quel. Une période que `update()`
	 * n'écrit pas garde aussi son contrat.
	 */
	public static function updateWithContract(Presence $e, array $properties, Contract $eContract): void {

		$fw = new \FailWatch();

		Presence::model()->beginTransaction();

			self::update($e, $properties);

			if($fw->ok()) {
				ContractLib::synchronizeByPresence($e, $eContract);
			}

		Presence::model()->commit();

	}

	/**
	 * Effacer la dernière période sort la personne de l'équipe, comme le fait `TeammateLib::leave()` : une fiche sans
	 * période n'a qu'un état, quel que soit le geste qui y mène. La période se relit, l'appelant pouvant n'en tenir que
	 * l'identifiant.
	 */
	public static function delete(Presence $e): void {

		Presence::model()->beginTransaction();

			$ePresence = Presence::model()
				->select(['structure', 'user'])
				->whereId($e)
				->get();

			if($ePresence->notEmpty()) {

				// Toutes les périodes de la personne avant le premier effacement : deux effacements qui verrouilleraient
				// chacun la sienne d'abord s'attendraient ensuite l'un l'autre au décompte de ce qui reste.
				Presence::model()
					->select('id')
					->whereStructure($ePresence['structure'])
					->whereUser($ePresence['user'])
					->option('for-update')
					->getCollection();

			}

			if(self::isKeptByHr($e)) {

				Presence::fail('deleteHrClosed');
				Presence::model()->commit();
				return;

			}

			self::deleteKeepingTeam($e);

			if($ePresence->notEmpty()) {
				TeammateLib::deleteWithoutPresence($ePresence['structure'], $ePresence['user']);
			}

		Presence::model()->commit();

	}

	/**
	 * Ce que dit le panneau de la période avant de l'effacer. La question que pose `deleteUnlessLast()` se relit sous
	 * verrou : ici, le geste n'a pas encore eu lieu.
	 */
	public static function isLast(Presence $e): bool {

		$e->expects(['structure', 'user']);

		return (Presence::model()
			->whereStructure($e['structure'])
			->whereUser($e['user'])
			->count() === 1);

	}

	/**
	 * Efface la période sauf si c'est la dernière de la personne, et ne rend FALSE que pour la dernière : un refus des
	 * absences qu'elle emporte, ou de la RH fermée (`isKeptByHr()`), n'efface rien et se lit sur le FailWatch de
	 * l'appelant. La question se pose sous le verrou de toutes ses périodes : posée avant la transaction, deux
	 * effacements simultanés y répondraient chacun qu'il en reste une autre, et la personne n'en aurait plus aucune.
	 */
	public static function deleteUnlessLast(Presence $e): bool {

		$e->expects(['structure', 'user']);

		Presence::model()->beginTransaction();

			$cPresence = Presence::model()
				->select('id')
				->whereStructure($e['structure'])
				->whereUser($e['user'])
				->option('for-update')
				->getCollection();

			if(self::isKeptByHr($e)) {

				Presence::fail('deleteHrClosed');
				Presence::model()->commit();
				return TRUE;

			}

			$delete = ($cPresence->count() > 1);

			if($delete) {
				self::deleteKeepingTeam($e);
			}

		Presence::model()->commit();

		return $delete;

	}

	/**
	 * Sans l'offre qui ouvre la RH, une période qui porte un contrat ou des absences ne s'efface pas : son effacement les
	 * emporterait, alors que la structure ne les voit plus et les retrouve à la reprise de l'offre. Une période nue
	 * s'efface toujours, l'équipe restant gratuite. Les absences sont celles que l'effacement toucherait, comme le
	 * panneau les annonce (`AbsenceLib::getByPresence()`). L'effacement la lit dans sa transaction, sous son verrou ; le
	 * panneau la lit hors de toute transaction pour ne pas proposer le geste, et c'est la lecture du geste qui décide.
	 */
	public static function isKeptByHr(Presence $e): bool {

		$ePresence = Presence::model()
			->select(['id', 'structure', 'user', 'from', 'to'])
			->whereId($e)
			->option('for-update')
			->get();

		if(
			$ePresence->empty() or
			$ePresence['structure']->acceptHrOffer()
		) {
			return FALSE;
		}

		return (
			ContractLib::getByPresence($ePresence)->notEmpty() or
			AbsenceLib::getByPresence($ePresence)->notEmpty()
		);

	}

	/**
	 * La période seule, pour qui décide lui-même du sort de la personne. Ses absences perdent les jours qu'aucune autre
	 * période ne couvre, et s'effacent s'il ne leur en reste aucun (décidé le 06/11, `AbsenceLib::prepareOutOfPresence()`).
	 * La période se relit sous verrou, l'appelant pouvant n'en tenir que l'identifiant, et un refus n'efface rien.
	 */
	public static function deleteKeepingTeam(Presence $e): void {

		$fw = new \FailWatch();

		Presence::model()->beginTransaction();

			$ePresenceSaved = Presence::model()
				->select(['structure', 'user', 'from', 'to'])
				->whereId($e)
				->option('for-update')
				->get();

			if($ePresenceSaved->notEmpty()) {
				[$cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled] = AbsenceLib::prepareOutOfPresence($ePresenceSaved['structure'], $ePresenceSaved['user'], $ePresenceSaved['from'], $ePresenceSaved['to']);
			} else {
				[$cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled] = [new \Collection(), new \Collection(), new \Collection()];
			}

			if($fw->ok()) {

				ContractLib::deleteByPresence($e);

				parent::delete($e);

				AbsenceLib::writeOutOfPresence($cAbsenceKept, $cAbsenceSplit, $cAbsenceCanceled);

			}

		Presence::model()->commit();

	}

	/**
	 * Les structures actives où le compte est au planning aujourd'hui ou plus tard, d'où sa suppression le retire
	 * (`TeammateLib::leaveByUser()`, décidé le 03/12). Les adhésions se lisent de tout statut, et donc pas
	 * par `StructureLib::getByUser()`, qui ne rend que celles qui ouvrent la structure : une personne à qui l'on a
	 * retiré tout rôle reste au planning. Les périodes se lisent ensuite structure par structure, chacune
	 * dans sa base, par l'index `(structure, user)`. Ouvrir une base la migre : supprimer un compte peut faire
	 * avancer la version de plusieurs bases.
	 */
	public static function getStructuresOpenByUser(\user\User $eUser): \Collection {

		$cStructure = \structure\Member::model()
			->select(['structure' => ['name', 'type', 'status', 'version']])
			->whereUser($eUser)
			->getCollection()
			->getColumnCollection('structure', 'structure')
			->find(fn(\structure\Structure $eStructure) => (
				$eStructure['type'] === \structure\Structure::PRODUCER and
				$eStructure['status'] === \structure\Structure::ACTIVE
			));

		if($cStructure->empty()) {
			return new \Collection();
		}

		return \structure\StructureLib::keepConnection(fn() => $cStructure->find(function(\structure\Structure $eStructure) use($eUser) {

			\structure\StructureLib::connectDatabase($eStructure);

			return Presence::model()
				->whereStructure($eStructure)
				->whereUser($eUser)
				->or(
					fn() => $this->whereTo(NULL),
					fn() => $this->whereTo('>=', \Clock::date())
				)
				->exists();

		}));

	}

	public static function fillUsers(\structure\Structure $eStructure, \Collection $cUser): void {

		\user\User::model()
			->select([
				'cPresence' => Presence::model()
					->select(Presence::getSelection())
					->whereStructure($eStructure)
					->sort([
						'from' => SORT_ASC
					])
					->delegateCollection('user')
			])
			->get($cUser);

	}

	public static function getByUser(\structure\Structure $eStructure, \user\User $eUser): \Collection {

		$selectPresence = Presence::getSelection();

		// RH éteinte, rien de la RH ne se lit, et la fiche d'une personne n'a pas de colonne Contrat.
		if($eStructure->acceptHr()) {
			$selectPresence['eContract'] = Contract::model()
				->select(Contract::getSelection())
				->delegateElement('presence');
		}

		return Presence::model()
			->select($selectPresence)
			->whereUser($eUser)
			->whereStructure($eStructure)
			->sort([
				'from' => SORT_DESC
			])
			->getCollection();

	}

	/**
	 * Les périodes d'une personne qui touchent `$start` à `$stop`, la plus récente d'abord, chacune avec son contrat
	 * (`eContract`, vide sans contrat).
	 */
	public static function getByUserBetween(\structure\Structure $eStructure, \user\User $eUser, string $start, string $stop): \Collection {

		$ccPresence = self::getByUsersBetween($eStructure, new \Collection([$eUser['id'] => $eUser]), $start, $stop);

		return $ccPresence->offsetExists($eUser['id']) ? $ccPresence[$eUser['id']] : new \Collection();

	}

	/**
	 * Les périodes de chaque personne de `$cUser` qui touchent `$start` à `$stop`, par personne, la plus récente
	 * d'abord, chacune avec son contrat (`eContract`, vide sans contrat).
	 */
	public static function getByUsersBetween(\structure\Structure $eStructure, \Collection $cUser, string $start, string $stop): \Collection {

		return Presence::model()
			->select(Presence::getSelection() + [
				'eContract' => Contract::model()
					->select(Contract::getSelection())
					->delegateElement('presence')
			])
			->whereStructure($eStructure)
			->whereUser('IN', $cUser)
			->whereFrom('<=', $stop)
			->or(
				fn() => $this->whereTo('>=', $start),
				fn() => $this->whereTo(NULL)
			)
			->sort([
				'from' => SORT_DESC
			])
			->getCollection(NULL, NULL, ['user', NULL]);

	}

	public static function isPresentBetween(\structure\Structure $eStructure, \user\User $eUser, string $start, ?string $stop): bool {

		return Presence::model()
			->or(
				fn() => $this
					->whereFrom('<=', $start)
					->whereTo(NULL),
				fn() => $this
					->whereFrom('<=', $start)
					->whereTo('>=', $start),
				// Une période qui commence après `$start` chevauche si elle commence au plus tard à `$stop`, qu'elle
				// ait une fin ou non : sa propre fin n'y change rien.
				fn() => $this
					->whereFrom('>', $start)
					->whereFrom('<=', $stop, if: $stop !== NULL)
			)
			->whereStructure($eStructure)
			->whereUser($eUser)
			->exists();

	}

	/**
	 * Si la journée de `$date` se saisit, la règle de `Presence::isDateWorkable()` lue en base.
	 */
	public static function isWorkable(\structure\Structure $eStructure, \user\User $eUser, string $date): bool {

		return (
			self::isPresentBetween($eStructure, $eUser, $date, $date) or
			Presence::model()
				->whereStructure($eStructure)
				->whereUser($eUser)
				->exists() === FALSE
		);

	}

	/**
	 * Si chaque jour de `$start` à `$stop` est dans une période de la personne, la règle de
	 * `Presence::isRangePresent()` lue en base.
	 */
	public static function isPresentThroughout(\structure\Structure $eStructure, \user\User $eUser, string $start, string $stop): bool {

		$cPresence = Presence::model()
			->select(['from', 'to'])
			->whereStructure($eStructure)
			->whereUser($eUser)
			->whereFrom('<=', $stop)
			->or(
				fn() => $this->whereTo('>=', $start),
				fn() => $this->whereTo(NULL)
			)
			->getCollection();

		return Presence::isRangePresent($cPresence, $start, $stop);

	}

	/**
	 * Les périodes qui touchent `$start` à `$stop`, ou qui ne finissent pas avant `$start` quand `$stop` est nul.
	 * Par défaut, seuls les comptes actifs : un compte suspendu est écarté comme un compte fermé. `$withClosed`
	 * garde tous les comptes, pour une lecture du passé où une personne partie a pourtant travaillé.
	 * `$properties` remplace la sélection par défaut, qui relit les comptes : un appelant qui les tient déjà s'en passe.
	 */
	public static function getBetween(\structure\Structure $eStructure, string $start, ?string $stop, bool $withClosed = FALSE, array $properties = []): \Collection {

		if($properties === []) {
			$properties = Presence::getSelection();
		}

		$ccPresence = Presence::model()
			->select($properties)
			->whereFrom('<=', $stop, if: $stop !== NULL)
			->or(
				fn() => $this->whereTo('>=', $start),
				fn() => $this->whereTo(NULL)
			)
			->whereStructure($eStructure)
			->sort([
				'from' => SORT_DESC
			])
			->getCollection(NULL, NULL, ['user', NULL]);

		if($withClosed or $ccPresence->empty()) {
			return $ccPresence;
		}

		// Le statut du compte se lit à part : une période se lit dans la base de sa structure, un compte dans la
		// base commune, et une requête ne joint jamais les deux.
		$users = \user\User::model()
			->select('id')
			->whereId('IN', $ccPresence->getKeys())
			->whereStatus(\user\User::ACTIVE)
			->getColumn('id');

		// Les clés retenues se prennent sur les périodes et non sur les comptes, pour garder l'ordre des périodes.
		// `findByKeys()` rend une collection neuve, de profondeur 1 : le groupement par personne se repose.
		return $ccPresence
			->findByKeys(array_values(array_intersect($ccPresence->getKeys(), $users)))
			->setDepth($ccPresence->getDepth());

	}

	/**
	 * Les périodes d'une personne sans compte passent au compte qui la remplace (`structure\MemberLib::transferGhost()`), leurs contrats avec elles.
	 */
	public static function transferUser(\structure\Structure $eStructure, \user\User $eUserFrom, \user\User $eUserTo): void {

		// Écriture de masse : toutes les périodes de la personne changent de titulaire, sans rien d'autre à recalculer.
		Presence::model()
			->whereStructure($eStructure)
			->whereUser($eUserFrom)
			->update([
				'user' => $eUserTo
			]);

	}

}
?>
