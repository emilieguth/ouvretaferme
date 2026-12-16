<?php
namespace security;

/**
 * Les refus d'accès (403) rendus à un compte connecté, par compte, structure, module et heure : le seul relevé qui voit
 * un compte essayer les données d'une structure qui n'est pas la sienne. Rien n'est bloqué : le résumé quotidien des
 * accès compte les comptes refusés sur `refusalStructures` structures ou plus dans la journée (`countSpread()`).
 *
 * La source est le journal des erreurs, qui garde chaque `\NotAllowedAction` construit en dev et en production
 * (`\NotAction::__construct()`), avec le compte connecté et l'adresse demandée, trente jours comme `KEEP_DAYS`. Le
 * cron horaire (`watch()`) recalcule les heures closes depuis ce journal : une heure se réécrit en entier, donc un
 * passage rejoué ou manqué ne compte jamais deux fois ni ne perd rien.
 *
 * Seules comptent les lignes dont le message entier a une forme que le code produit : `MESSAGE`, ancré aux deux bouts,
 * ou `MESSAGE_START` suivi d'un texte de `TEXTS`, comparé à l'identique. Un refus peut recopier un texte du client,
 * l'en-tête `Origin` par exemple, et un motif ouvert à la fin compterait un message que le client aurait complété.
 *
 * Aucune colonne du journal ne porte la structure : elle se lit dans l'adresse, dans le message, ou sur l'élément refusé
 * (`getStructures()`). Un élément d'une base de structure refusé hors d'une adresse de ferme ou de groupe reste sans
 * structure, et hors du compte du résumé.
 */
class RefusalLib extends RefusalCrud {

	const KEEP_DAYS = 30;

	// Ce qu'écrit `\NotAllowedAction` sur un élément (`\Element::validate()`) ou sans argument : rien, ou un module et son
	// identifiant, puis la méthode de droit refusée. Sans argument, le message finit par « : », que le journal rend sans
	// son espace finale : le modèle relit une chaîne sans ses blancs de bout.
	const MESSAGE = '~^Data access is not allowed(?::(?: (?:([a-z][a-zA-Z]*\\\\[A-Z][A-Za-z]*)(?: #([0-9]+))?)?)?)?(?: \(can not validate [A-Za-z]+\))?\z~';

	const MESSAGE_START = 'Data access is not allowed';

	// Les refus à texte fixe du code applicatif, avec le fichier qui les lève : un texte renommé sortirait du relevé en
	// silence, `Refusal.t.php` relit donc chaque fichier.
	const TEXTS = [
		'Avatar' => 'base/media/lib/UserVignette.l.php',
		'Notes are read by note readers only' => 'base/note/page/note.p.php',
		'Notebook requester is no longer a member' => 'base/note/page/pdf.p.php',
		'Not member' => 'base/structure/page/member.p.php',
		'canWrite' => 'commercialisation/amap/lib/ProducerPhoto.l.php',
		'Rating without consent' => 'production/plant/page/varietyRating.p.php',
	];

	// L'adresse d'une ferme ou d'un groupe, au début du chemin qui suit l'hôte : une query ne choisit pas la structure.
	// Neuf chiffres au plus, sous la borne de la colonne : une adresse plus longue est sans structure, plutôt qu'une
	// heure qui ne s'écrit plus.
	const ADDRESS = '~^[^/]*/(?:ferme|groupe)/([0-9]{1,9})(?:[/?]|\z)~';

	/**
	 * Recalcule les deux dernières heures closes, et à 6 h la veille entière : le journal des erreurs rejoue à 5 h 47 les
	 * erreurs qu'il n'avait pas pu écrire, à leur heure d'origine (`\dev\ErrorPhpLib::replaySpool()`), et le résumé de la
	 * veille part à 8 h. L'heure en cours n'est jamais lue.
	 */
	public static function watch(): void {

		$hours = [
			date('Y-m-d H:00:00', \Clock::shift('-2 hour')),
			date('Y-m-d H:00:00', \Clock::shift('-1 hour')),
		];

		if(\Clock::format('H') === '06') {

			$yesterday = date('Y-m-d', \Clock::shift('-1 day'));

			for($hour = 0; $hour < 24; $hour++) {
				$hours[] = $yesterday.' '.sprintf('%02d', $hour).':00:00';
			}

		}

		foreach(array_unique($hours) as $hour) {
			self::pour($hour);
		}

	}

	/**
	 * L'heure s'efface puis se réécrit dans une transaction : deux passages qui se croisent ne la comptent pas deux fois,
	 * l'index unique ne protégeant pas les lignes dont la structure ou le module est vide. Sur une heure vide, ils
	 * peuvent s'interbloquer, MySQL en annule un, qui se rejoue une fois.
	 */
	public static function pour(string $hour): void {

		$counts = self::getCounts($hour);

		for($attempt = 1; ; $attempt++) {

			Refusal::model()->beginTransaction();

			try {

				// Une écriture de masse : l'heure entière se remplace, et aucune ligne n'a à être lue pour s'effacer
				Refusal::model()
					->whereHour($hour)
					->delete();

				foreach($counts as $count) {
					self::create(new Refusal($count + ['hour' => $hour]));
				}

				Refusal::model()->commit();

				return;

			} catch(\DeadLockException $e) {

				Refusal::model()->rollBack();

				if($attempt === 2) {
					throw $e;
				}

			}

		}

	}

	/**
	 * Les refus d'une heure, par compte, structure et module.
	 */
	public static function getCounts(string $hour): array {

		$cError = \dev\Error::model()
			->select(['user', 'request', 'message'])
			->where('createdAt', '>=', $hour)
			->where('createdAt', '<', date('Y-m-d H:i:s', strtotime($hour.' +1 hour')))
			->whereType(\dev\Error::UNEXPECTED)
			->whereMode('!=', 'cli')
			->whereUser('!=', NULL)
			->whereMessage('LIKE', self::MESSAGE_START.'%')
			->getCollection();

		$refusals = [];
		$elements = [];

		foreach($cError as $eError) {

			$refusal = self::read($eError['message'], $eError['request']);

			if($refusal === NULL) {
				continue;
			}

			$refusal['user'] = $eError['user']['id'];
			$refusals[] = $refusal;

			if($refusal['structure'] === NULL and $refusal['element'] !== NULL) {
				$elements[$refusal['module']][] = $refusal['element'];
			}

		}

		$structures = [];

		foreach($elements as $module => $ids) {
			$structures[$module] = self::getStructures($module, array_unique($ids));
		}

		$counts = [];

		foreach($refusals as $refusal) {

			$structure = $refusal['structure'];

			// Un élément absent de sa table, ou sans structure, n'a pas de ligne dans ce que getStructures() rend
			if($structure === NULL and $refusal['element'] !== NULL) {
				$structure = $structures[$refusal['module']][$refusal['element']] ?? NULL;
			}

			$key = $refusal['user'].':'.$structure.':'.$refusal['module'];

			$counts[$key] ??= [
				'user' => new \user\User(['id' => $refusal['user']]),
				'structure' => ($structure === NULL) ? new \structure\Structure() : new \structure\Structure(['id' => $structure]),
				'module' => $refusal['module'],
				'count' => 0,
			];

			$counts[$key]['count']++;

		}

		return array_values($counts);

	}

	/**
	 * Le module, l'élément et la structure qu'un refus nomme, ou NULL quand son message n'a pas une forme que le code
	 * produit. La structure vient de l'adresse, puis d'un refus sur la structure elle-même ; sinon l'élément la porte
	 * peut-être, que `getCounts()` lit en une fois.
	 */
	public static function read(string $message, string $request): ?array {

		if(preg_match(self::MESSAGE, $message, $match)) {
			// Un groupe facultatif resté vide se rend en chaîne vide, ou manque quand il est le dernier
			$module = (($match[1] ?? '') === '') ? NULL : $match[1];
			$element = (($match[2] ?? '') === '') ? NULL : (int)$match[2];
		} else if(array_any(array_keys(self::TEXTS), fn(string $text) => $message === self::MESSAGE_START.': '.$text)) {
			$module = NULL;
			$element = NULL;
		} else {
			return NULL;
		}

		if(preg_match(self::ADDRESS, $request, $address)) {
			$structure = (int)$address[1];
		// Neuf chiffres au plus, comme l'adresse : seule la structure va dans une colonne bornée, l'identifiant d'un autre
		// élément ne sert qu'à le relire, et les espèces d'une structure partent de deux milliards
		} else if($module === 'structure\\Structure' and $element !== NULL and $element <= 999999999) {
			$structure = $element;
		} else {
			$structure = NULL;
		}

		return [
			'module' => $module,
			'element' => $element,
			'structure' => $structure,
		];

	}

	/**
	 * La structure de chaque élément refusé d'un module de la base commune qui la porte. Un module d'une base de structure
	 * ne se lit pas depuis la base commune : il ne rend rien.
	 *
	 * @return array<int, int>
	 */
	public static function getStructures(string $module, array $ids): array {

		if(
			is_subclass_of($module, \Element::class) === FALSE or
			in_array(strstr($module, '\\', TRUE), \structure\StructureSetting::getPackages(), TRUE) or
			self::getElementClass($module)::model()->hasProperty('structure') === FALSE
		) {
			return [];
		}

		$structures = [];

		$cElement = self::getElementClass($module)::model()
			->select(['id', 'structure'])
			->whereId('IN', $ids)
			->getCollection();

		foreach($cElement as $eElement) {

			if($eElement['structure']->notEmpty()) {
				$structures[$eElement['id']] = $eElement['structure']['id'];
			}

		}

		return $structures;

	}

	/**
	 * @return class-string<\Element>
	 */
	private static function getElementClass(string $module): string {
		return $module;
	}

	/**
	 * Les comptes refusés sur `refusalStructures` structures distinctes ou plus pendant la journée.
	 */
	public static function countSpread(string $day): int {

		$structures = AccessEventLib::getThreshold('refusalStructures');

		if($structures === NULL) {
			return 0;
		}

		return Refusal::model()
			->select([
				'user',
				'structures' => new \Sql('COUNT(DISTINCT structure)', 'int'),
			])
			->where('hour', '>=', $day.' 00:00:00')
			->where('hour', '<', date('Y-m-d', strtotime($day.' +1 day')).' 00:00:00')
			->whereStructure('!=', NULL)
			->group('user')
			->having('structures >= '.$structures)
			->getCollection()
			->count();

	}

	public static function clean(): void {

		Refusal::model()
			->where('hour < NOW() - INTERVAL '.self::KEEP_DAYS.' DAY')
			->delete();

	}

}
?>
