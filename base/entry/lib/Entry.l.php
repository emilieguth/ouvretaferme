<?php
namespace entry;

/**
 * Le moteur du champ de saisie : du texte vers une réponse, puis de la réponse vers une écriture.
 *
 * `read()` ne prend que du texte, et c'est voulu : les jetons que l'écran pose ne sont qu'une aide à
 * la frappe, la même phrase tapée d'un trait doit rendre la même réponse (`Grammar.t.php`). Une
 * route vocale pourra donc l'appeler telle quelle.
 *
 * La réponse est un tableau aux clés figées par `Response.t.php` :
 * - `intention` : la clé de l'intention trouvée, `NULL` sinon ;
 * - `object` : l'élément que l'intention a reconnu (une espèce pour la récolte), vide s'il n'est pas
 *   encore nommé, `NULL` tant qu'aucune intention n'est trouvée, faute de savoir de quel objet il
 *   s'agirait ;
 * - `named` : les mots de la phrase qui ont nommé l'objet, découpés comme `split()`, `NULL` tant qu'il
 *   n'est pas nommé. L'écran les retire du champ quand un jeton de série prend la place de l'espèce ;
 * - `cultivation` : la culture retenue, vide tant qu'elle ne l'est pas ;
 * - `task` : l'intervention retenue pour un temps seul (`TimeIntentionLib`) ou pour la coche
 *   (`DoneIntentionLib`), vide tant qu'elle ne l'est pas. Une coche qui demande encore (`ASK`) sans poser de
 *   question porte ici l'intervention déjà faite ce jour-là : il n'y a plus rien à cocher ;
 * - `date` : le jour de l'écriture, aujourd'hui ou celui que la phrase dit (`DateComplementLib`) ;
 * - `dateFixed` : le jour est celui de la case de récolte qui ouvre la saisie, aucune puce ne le change ;
 * - `mode` : `add`, ajouter à ce qui est déjà écrit ;
 * - `complements` : la valeur de chaque complément inscrit, `NULL` s'il n'a rien lu ;
 * - `complementsNamed` : par complément, les mots de la phrase qu'il a lus, découpés comme `split()`, aucun
 *   s'il n'a rien lu. L'écran les retire du champ quand une puce dit le complément à leur place (`EntryField.pick()`) ;
 * - `question` : l'unique question posée, `NULL` sinon ;
 * - `confirmation` : ce que l'écriture fera, en données, `NULL` tant qu'elle ne peut pas se faire ;
 * - `outcome` : `write`, `ask`, `refuse` ou `navigate` ;
 * - `lines` : les lignes que l'intention lit elle-même après son objet, une par article d'une vente,
 *   vide pour une intention qui n'en lit pas ;
 * - `couple` : la variété et le calibre qu'une récolte lit après son espèce (`HarvestIntentionLib::readQualifiers()`),
 *   `NULL` pour une autre intention ou tant que l'espèce n'est pas posée ;
 * - `pending` : les mots que rien n'a réclamés, `NULL` s'il n'en reste aucun. Avant l'objet, ils
 *   servent à le chercher ; après, ils sont refusés, sauf s'ils cherchent encore une ligne ou une
 *   espèce (`IntentionLib::isSearching()`) ;
 * - `typing` : le mot en cours de frappe, découpé comme `split()`, `NULL` quand la phrase finit par une
 *   espace ;
 * - `blank` : la phrase n'a aucun mot, ni tapé ni posé par un jeton ;
 * - `refusal` : la raison du refus, `NULL` sinon, en données (`['reason' => …]`).
 */
class EntryLib {

	use \Notifiable;

	const string WRITE = 'write';
	const string ASK = 'ask';
	const string REFUSE = 'refuse';
	const string NAVIGATE = 'navigate';

	const string ADD = 'add';

	/**
	 * Le numéro de la lecture en cours : une phrase sans verbe se relit par chaque intention, et ce qu'elles
	 * partagent ne vaut que pour cette lecture (`getRead()`).
	 */
	private static int $read = 0;

	/**
	 * Les intentions, par clé : celles de `EntrySetting::INTENTIONS`, puis celles que les packages fermés
	 * déclarent par leur observateur, la vente. Sans eux, personne ne répond : la garde est
	 * `hasCommercialisationApp()`, jamais la présence d'un observateur. Une clé publique l'emporte sur une
	 * clé déclarée (`IntentionSentinel.t.php` refuse qu'elles se croisent).
	 */
	public static function getIntentions(): array {

		if(\structure\StructureSetting::hasCommercialisationApp() === FALSE) {
			return EntrySetting::INTENTIONS;
		}

		return EntrySetting::INTENTIONS + array_merge(...self::notify('getIntentions'));

	}

	/**
	 * Les clés des vignettes du « + » (`EntryUi::getCreate()`) dans l'ordre de l'univers de l'écran
	 * (`EntrySetting::CREATE_ORDER`), celui des écrans hors des trois univers pour `NULL` et pour les réglages. Une
	 * clé qu'aucun ordre ne nomme passe à la fin, dans l'ordre où elle est venue.
	 */
	public static function sortCreate(array $keys, ?string $section): array {

		if($section !== NULL and array_key_exists($section, EntrySetting::CREATE_ORDER)) {
			$order = EntrySetting::CREATE_ORDER[$section];
		} else {
			$order = EntrySetting::CREATE_ORDER_DEFAULT;
		}

		return array_values(array_unique(array_merge(array_intersect($order, $keys), $keys)));

	}

	/**
	 * Les intentions que le membre connecté peut écrire dans cette structure, les seules que le champ lit. C'est la
	 * seule porte du champ : le « + » (`StructureTemplate::hasEntry()`) et les routes (`entry.p.php`) n'en ont pas
	 * d'autre.
	 */
	public static function getAllowed(\structure\Structure $eStructure): array {

		// Une AMAP n'a jamais eu le champ : l'ancien drapeau la refusait (`DashboardSetting::isEnabled()`), et son retrait
		// le 2026-11-14 garde ce refus. Son administrateur tient tous les droits de rôle (`Member::isRole()`), donc seul le
		// type l'écarte. Une communauté ou une boutique reste sous la règle commune, celle des droits.
		if($eStructure->isAmap()) {
			return [];
		}

		$intentions = [];

		foreach(self::getIntentions() as $key => $intention) {

			/** @var class-string<IntentionLib> $intention */
			if(
				$intention::canWrite($eStructure) and
				$intention::acceptWrite($eStructure)
			) {
				$intentions[$key] = $intention;
			}

		}

		return $intentions;

	}

	/**
	 * La case d'un jour de récolte d'où part la phrase (`EntryUi::getHarvestCell()`) : sa culture, son jour et son
	 * couple variété · calibre, `NULL` hors d'une case. Le navigateur les poste : la culture doit être de la
	 * structure, et le couple passe par `build()` sur la sonde de la saisie à la semaine, avec les vérifications
	 * du panneau de récolte (`HarvestWeekLib::getCoupleProbe()`). Les noms du couple sont ceux que la ligne qui écrit dit.
	 * `part` dit la case d'une part, dont le couple est fixé même vide.
	 */
	public static function getCell(\structure\Structure $eStructure, array $cell): ?array {

		if($cell === []) {
			return NULL;
		}

		$cell += ['cultivation' => NULL, 'date' => NULL, 'variety' => NULL, 'harvestSize' => NULL, 'part' => NULL];

		if(
			\Filter::check('int32', $cell['cultivation']) === FALSE or
			\Filter::check('date', $cell['date']) === FALSE or
			in_array($cell['part'], [NULL, '1'], TRUE) === FALSE
		) {
			throw new \NotExpectedAction('Invalid cell');
		}

		$eCultivation = \series\CultivationLib::getById($cell['cultivation'], ['id', 'structure', 'plant'])->validate();
		$eCultivation->validateProperty('structure', $eStructure);

		$fw = new \FailWatch();

		$eTaskCouple = \planning\HarvestWeekLib::getCoupleProbe($eStructure, $eCultivation);
		$eTaskCouple->build(['variety', 'harvestSize'], $cell);

		$fw->validate();

		return [
			'eCultivation' => $eCultivation,
			'date' => $cell['date'],
			'part' => ($cell['part'] === '1'),
			'eVariety' => $eTaskCouple['variety']->empty() ? new \plant\Variety() : \plant\VarietyLib::getById($eTaskCouple['variety']['id'], ['id', 'name']),
			'eSize' => $eTaskCouple['harvestSize']->empty() ? new \plant\Size() : \plant\SizeLib::getById($eTaskCouple['harvestSize']['id'], ['id', 'name']),
		];

	}

	public static function getRead(): int {
		return self::$read;
	}

	/**
	 * Lit une phrase.
	 *
	 * `$answers` porte ce que l'écran a déjà répondu à une question (`cultivation`, l'id de la culture
	 * choisie ; `all`, l'élargissement à toutes les séries ; `task`, l'id de l'intervention choisie pour un
	 * temps ou pour la coche ; `addCultivation`, l'id de la culture sur laquelle ajouter au planning l'intervention qu'un temps
	 * ne trouve pas, et `addNoSeries`, l'id de l'espèce pour son ajout hors série ; `lines`, les ids que portent les
	 * jetons des lignes, dans l'ordre des lignes, l'objet choisi dans la liste compris ; `done`, le nombre de ces
	 * jetons qui figent une ligne entière, validée ; `status`, l'état choisi en puce, et `discount`, la remise de la
	 * vente ; `methods`, `tools` et `description`, ce qu'une intervention reçoit en plus, `describing`, sa
	 * description en cours d'écriture, et `chosen`, celles de ces familles que la personne a touchées, « Par » compris
	 * quand elle l'a dépliée ; `user`, l'id
	 * de la personne choisie en puce « Par » ; `again`, l'intention et l'id de l'objet de l'écriture précédente (`getAgainAnswer()`), et
	 * `dateKept`, le jour laissé par elle en jeton) : une réponse n'est pas un mot de la phrase.
	 * `cell` est la case d'un jour de récolte d'où part la phrase (`getCell()`), qui dit la série, le jour et le
	 * couple sans qu'un mot les nomme.
	 * `$cElement` rend les objets de l'intention, que l'écran propose tant que l'objet n'est pas nommé :
	 * les relire coûterait une seconde fois les requêtes de la lecture. `$readings` rend de même, pour une phrase
	 * sans verbe, sa lecture par chaque intention qui la lit sans verbe et les objets de celle-ci (`readImplicit()`),
	 * où le champ vide cherche ensuite (`search()`).
	 */
	public static function read(\structure\Structure $eStructure, string $text, array $answers = [], \Collection &$cElement = new \Collection(), array &$readings = []): array {

		self::$read++;

		$answers += ['cell' => NULL, 'again' => NULL, 'dateKept' => FALSE];

		$reading = self::readText($eStructure, $text, $answers, $cElement, FALSE, readings: $readings);

		// Un mot d'intention au milieu de la phrase n'en est le verbe que s'il la fait lire : « courgette fait 2 kg »
		// n'est pas une intervention faite refusée, mais une récolte. La phrase refusée se relit alors sans lui, et
		// cette lecture l'emporte si elle trouve une intention et ne refuse rien ou nomme son objet, dont le refus
		// dit alors ce qui manque vraiment (« tomate fait 0 kg » demande une quantité). Un objet lu avec le verbe
		// garde le verbe et son refus (« Sobio vente tomate 0 kg » reste une vente). En tête, le verbe tient
		// toujours, refusé ou non.
		if($reading['refusal'] !== NULL) {

			$words = self::split($text);
			$wordsVerb = $words;

			self::readIntention(self::getAllowed($eStructure), $wordsVerb);

			$positionVerb = array_key_first(array_diff_key($words, $wordsVerb));

			if($positionVerb !== NULL and $positionVerb !== array_key_first($words)) {

				$typing = self::getTyping($text, $words);
				$typed = ($typing !== NULL and $typing !== $positionVerb);

				$cElementWithout = new \Collection();
				$readingsWithout = [];
				$readingWithout = self::readText($eStructure, implode(' ', $wordsVerb).($typed ? '' : ' '), $answers, $cElementWithout, FALSE, readings: $readingsWithout);

				if(
					$reading['object']->empty() and
					$readingWithout['intention'] !== NULL and
					($readingWithout['refusal'] === NULL or $readingWithout['object']->notEmpty())
				) {
					$cElement = $cElementWithout;
					$readings = $readingsWithout;
					$reading = $readingWithout;
				}

			}

		}

		// Seuls le temps et la coche écrivent le temps d'un autre (`TimeIntentionLib::resolveUser()`) : toute autre
		// intention écrit celui de qui saisit, et le champ retire le jeton « Par » qu'elle ne lit pas.
		if(
			$reading['intention'] !== NULL and
			self::getIntentions()[$reading['intention']]::readsUser() === FALSE
		) {
			$reading['eUser'] = \user\ConnectionLib::getOnline();
		}

		// L'objet de l'écriture précédente, que le champ poste tant que rien n'est tapé derrière ses jetons
		// (`EntryField.reset()`), revient proposé tant que la phrase n'en nomme aucun.
		if(
			$reading['intention'] !== NULL and
			$reading['object']->empty() and
			$answers['again'] !== NULL and
			$answers['again']['intention'] === $reading['intention']
		) {
			$reading['cAgain'] = self::getIntentions()[$reading['intention']]::getAgain($cElement, $answers['again']['object']);
		}

		// Le jeton du jour que l'écriture précédente a laissé (`EntryField.reset()`) : l'écran dit que le jour est repris.
		$reading['dateKept'] = (
			$answers['dateKept'] and
			DateComplementLib::isDate($reading['complements']['date'])
		);

		return $reading;

	}

	/**
	 * L'objet de l'écriture précédente, posté `<intention>:<id>` : `['intention' => …, 'object' => …]`, ou `NULL`
	 * pour une valeur qui n'a pas cette forme.
	 */
	public static function getAgainAnswer(string $value): ?array {

		$parts = explode(':', $value);

		if(count($parts) !== 2 or ctype_digit($parts[1]) === FALSE) {
			return NULL;
		}

		return ['intention' => $parts[0], 'object' => (int)$parts[1]];

	}

	/**
	 * `$typingNamed` dit que l'objet est nommé par d'autres mots que celui en cours de frappe, même si
	 * seul un complément le fait trouver : ce mot va alors aux compléments.
	 *
	 * `$implicit` dit une phrase sans verbe (`readImplicit()`) : l'intention n'y cherche que ses objets qui se
	 * lisent ainsi (`IntentionLib::isImplicit()`), pour que les autres n'y soient ni nommés ni proposés.
	 */
	private static function readText(\structure\Structure $eStructure, string $text, array $answers, \Collection &$cElement, bool $typingNamed, bool $implicit = FALSE, array &$readings = []): array {

		$answers += ['cultivation' => NULL, 'all' => FALSE, 'task' => NULL, 'addCultivation' => NULL, 'addNoSeries' => NULL, 'lines' => [], 'done' => 0, 'keypad' => [], 'status' => NULL, 'discount' => NULL, 'days' => [], 'category' => NULL, 'methods' => [], 'tools' => [], 'description' => '', 'describing' => FALSE, 'chosen' => [], 'user' => NULL];

		$reading = self::getEmptyReading();

		$words = self::split($text);
		$typing = self::getTyping($text, $words);

		$reading['typing'] = ($typing === NULL) ? NULL : $words[$typing];
		$reading['blank'] = ($words === []);

		$intentions = self::getAllowed($eStructure);

		$wordsVerb = $words;

		$reading['intention'] = self::readIntention($intentions, $words);
		$positionsVerb = array_keys(array_diff_key($wordsVerb, $words));
		$reading['verb'] = array_values(array_diff_key($wordsVerb, $words));

		// La case d'un jour de récolte dit le verbe et le jour : la phrase y est toujours une récolte, lue au jour de
		// la case. Un autre verbe se refuse une fois l'objet posé, que l'écran du refus lit.
		$verbOther = FALSE;

		if($answers['cell'] !== NULL) {

			$verbOther = ($reading['intention'] !== NULL and $reading['intention'] !== 'harvest');

			$reading['intention'] = 'harvest';
			$reading['date'] = $answers['cell']['date'];
			$reading['dateFixed'] = TRUE;

		}

		$cElement = new \Collection();

		if($reading['intention'] === NULL) {

			$readingImplicit = ($words === []) ? NULL : self::readImplicit($eStructure, $text, $answers, $cElement, $readings);

			if($readingImplicit !== NULL) {
				return $readingImplicit;
			}

			$reading['pending'] = self::getPending($words);
			$reading['outcome'] = self::ASK;

			$wordsUnclaimed = self::getUnclaimed($eStructure, $words, $typing);

			// Une phrase que les compléments prennent toute, comme le jour gardé après une écriture, ne commence
			// aucun verbe : les intentions se proposent toutes, et la phrase reste dans le champ derrière celle choisie.
			// En frappe, le dernier mot peut encore commencer un verbe, qui filtre alors les intentions.
			if(
				$words !== [] and
				$wordsUnclaimed === [] and
				($typing === NULL or self::findIntentions($eStructure, $reading['pending']) === [])
			) {
				$reading['pending'] = NULL;
				return $reading;
			}

			$unknown = self::readUnknown($eStructure, $reading, $wordsUnclaimed, $typing);

			if($unknown !== NULL) {

				self::refuse($reading, ['reason' => 'unknown', 'value' => $unknown, 'intentions' => array_keys(self::getAllowed($eStructure))]);

				// Les intentions se proposent toutes sous le refus, pour repartir d'un verbe : la phrase reste
				// dans le champ, aucune n'en commençant le mot.
				$reading['pending'] = NULL;

			}

			return $reading;

		}

		/** @var class-string<IntentionLib> $intention */
		$intention = $intentions[$reading['intention']];

		$cElement = self::getObjects($eStructure, $intention, $reading, $implicit);

		$wordsObject = $words;

		$reading['object'] = $intention::readObject($cElement, $words);

		if($reading['object']->notEmpty()) {
			$reading['named'] = array_values(array_diff_key($wordsObject, $words));
		}

		// La case lit l'espèce de sa série, nommée ou non. Une autre espèce nommée ne s'écrirait pas sur cette série.
		if($answers['cell'] !== NULL) {

			$plant = $answers['cell']['eCultivation']['plant']['id'];

			if($verbOther or ($reading['object']->notEmpty() and $reading['object']['id'] !== $plant)) {
				self::refuse($reading, ['reason' => 'cell']);
				return $reading;
			}

			$refusal = $intention::getDateRefusal($reading['date']);

			if($refusal !== NULL) {
				self::refuse($reading, $refusal);
				return $reading;
			}

			if($cElement->offsetExists($plant) === FALSE) {
				self::refuse($reading, ['reason' => 'cellSeries']);
				return $reading;
			}

			$reading['object'] = $cElement[$plant];

		}

		if($reading['object']->notEmpty()) {
			$intention::readQualifiers($eStructure, $reading, $words, $cElement);
		}

		// Derrière l'objet nommé, un mot d'intention qui reste ne dit rien, le verbe étant déjà lu, sauf pour une
		// intention qui lit le reste en noms, que le mot peut commencer (« Vente directe », un produit).
		if($reading['object']->notEmpty() and $intention::readsRest() === FALSE) {
			$words = self::withoutVerbs($intentions, $words);
		}

		$wordsLinked = $words;

		// Les liaisons ne se retirent qu'après l'objet, dont le nom peut en porter une (« Pomme de terre »).
		// Tant que l'objet n'est pas nommé, le mot en cours de frappe reste le début de son nom, même quand il
		// s'écrit comme une liaison : « des » commence Désherbage.
		$typingObject = $reading['object']->empty() ? $typing : NULL;

		$words = array_filter($words, fn(string $word, int $position) => ($position === $typingObject or in_array($word, EntrySetting::LINKS, TRUE) === FALSE), ARRAY_FILTER_USE_BOTH);
		$links = array_diff_key($wordsLinked, $words);

		// Tant que l'objet n'est pas nommé, le mot en cours de frappe en est le début : aucun complément
		// ne le réclame, sinon « b » deviendrait des bottes et ne filtrerait plus les espèces.
		$typingComplement = ($reading['object']->notEmpty() or $typingNamed) ? $typing : NULL;

		$complements = self::getComplements($reading['intention']);

		$wordsRead = $words;

		self::readComplements($reading, $words, $complements, $typingComplement, $links);

		$reading['typingPrefix'] = self::isTypingPrefix($wordsRead, $words, $typingComplement, $complements, $reading['intention'], $links);

		$reading['pending'] = self::getPendingRead($intention, $reading, $cElement, $wordsRead, $words, $links, $typingComplement);

		$date = $reading['date'];

		foreach($complements as $key => $complement) {
			$complement::apply($reading, $reading['complements'][$key]);
		}

		if($reading['refusal'] !== NULL) {
			return $reading;
		}

		if($answers['cell'] !== NULL and $reading['date'] !== $answers['cell']['date']) {
			self::refuse($reading, ['reason' => 'cellDate']);
			return $reading;
		}

		// Les objets ont été lus à la date du jour, avant qu'un complément n'en dise une autre ou ne les
		// restreigne : ce que l'écran propose et ce que l'intention résout (la phase, la saison, le récolté
		// du jour) se relisent à la date dite, avec les compléments qui les restreignent. Les compléments,
		// eux, ne dépendent pas de la date.
		$narrowing = array_filter($complements, fn(string $complement, string $key) => $complement::narrowsObjects($reading['complements'][$key]), ARRAY_FILTER_USE_BOTH);

		// Sans verbe, un complément peut aussi rendre lisibles des objets que la lecture sans lui écartait
		// (`IntentionLib::widensObjects()`) : « rh 1 h » se relit avec l'action RH.
		$widened = ($implicit and $reading['object']->empty() and $intention::widensObjects($reading));

		if($reading['date'] !== $date or $narrowing !== [] or $widened) {

			$refusal = ($reading['date'] !== $date) ? $intention::getDateRefusal($reading['date']) : NULL;

			if($refusal !== NULL) {
				self::refuse($reading, $refusal);
				return $reading;
			}

			// Élargie seulement, la lecture reprend les objets du jour que l'intention garde, sans requête. Un jour
			// dit ou un complément qui restreint les relit à partir de ceux déjà lus.
			$cElementRead = ($reading['date'] === $date and $narrowing === []) ? new \Collection() : $cElement;

			$cElement = self::getObjects($eStructure, $intention, $reading, $implicit, $cElementRead);

			if($reading['object']->notEmpty()) {

				// Le refus nomme ce qui a écarté l'objet : le complément qui restreint, sinon le jour dit.
				if($cElement->offsetExists($reading['object']['id']) === FALSE) {

					if($narrowing === []) {
						self::refuse($reading, ['reason' => 'dated', 'object' => $reading['object']]);
					} else {
						$key = array_key_first($narrowing);
						self::refuse($reading, ['reason' => $key, 'object' => $reading['object'], 'value' => $reading['complements'][$key]]);
					}

					return $reading;

				}

				$reading['object'] = $cElement[$reading['object']['id']];

			} else {

				// Un nom absent des objets du jour peut désigner un objet du jour dit ou de la saison dite, une
				// série de la saison passée. Les liaisons restent parmi les mots, un nom pouvant en porter une (« Pomme de terre »).
				$wordsObject = array_filter($wordsLinked, fn(string $word, int $position) => (array_key_exists($position, $words) or in_array($word, EntrySetting::LINKS, TRUE)), ARRAY_FILTER_USE_BOTH);
				$wordsLeft = $wordsObject;

				$reading['object'] = $intention::readObject($cElement, $wordsLeft);

				if($reading['object']->notEmpty()) {

					$reading['named'] = array_values(array_diff_key($wordsObject, $wordsLeft));

					// Le mot en cours de frappe a été pris pour le début de l'objet, qui manquait, et aucun complément
					// ne l'a lu (`$typingComplement`). L'objet nommé sans lui par le jour ou la saison dite, la phrase se
					// relit en le donnant aux compléments, par tout le chemin de la lecture : « hi », début de « hier »,
					// change le jour, et « k » l'unité, comme sur « courgette 3 hi » ou « courgette 3 k ».
					if($typing !== NULL and $typingNamed === FALSE and array_key_exists($typing, $wordsLeft)) {
						return self::readText($eStructure, $text, $answers, $cElement, TRUE, $implicit);
					}

					// Les compléments ont lu la phrase avant que l'objet ne soit nommé, et un nom de variété à chiffre
					// (« Détroit 2 ») leur a donné son nombre. Les qualificatifs se lisent donc sur toute la phrase, les
					// mots de l'objet retirés, et les compléments se relisent sur ce qu'ils laissent, comme quand
					// l'objet est nommé d'emblée.
					$wordsQualified = array_diff_key($wordsLinked, array_diff_key($wordsObject, $wordsLeft));

					$intention::readQualifiers($eStructure, $reading, $wordsQualified, $cElement);

					$wordsLinkedQualified = $wordsQualified;
					$wordsQualified = self::withoutLinks($wordsQualified);
					$linksQualified = array_diff_key($wordsLinkedQualified, $wordsQualified);

					$reading['complements'] = self::getEmptyReading()['complements'];

					$wordsRead = $wordsQualified;

					self::readComplements($reading, $wordsQualified, $complements, $typingComplement, $linksQualified);

					$reading['typingPrefix'] = self::isTypingPrefix($wordsRead, $wordsQualified, $typingComplement, $complements, $reading['intention'], $linksQualified);

					foreach($complements as $key => $complement) {
						$complement::apply($reading, $reading['complements'][$key]);
					}

					if($reading['refusal'] !== NULL) {
						return $reading;
					}

					$reading['pending'] = self::getPendingRead($intention, $reading, $cElement, $wordsRead, $wordsQualified, $linksQualified, $typingComplement);

				}

			}

		}

		if($reading['object']->empty()) {

			$reading['outcome'] = self::ASK;

			// Les mots en attente qui finissent la phrase peuvent encore commencer un nom plus long : « pomme de ».
			$withoutLinks = fn(array $words) => array_values(array_diff($words, EntrySetting::LINKS));
			$ending = (
				$reading['pending'] !== NULL and
				array_slice($withoutLinks(self::split($reading['pending'])), -1) === array_slice($withoutLinks($wordsVerb), -1)
			);

			// Suivi d'autres mots, ou d'une espace qu'aucun nom ne continue par un autre mot, un nom que l'intention
			// écarte est fini : « courge 2 kg » et « courge␠ » disent que Courge n'a pas de série, la liste ne cherche
			// pas Courgette, qui commence pareil.
			if(
				$reading['pending'] !== NULL and
				(
					$ending === FALSE or
					($reading['typing'] === NULL and self::findObjects($cElement, $reading['pending'], finished: TRUE)->empty())
				) and
				self::findObjects($cElement, $reading['pending'])->notEmpty()
			) {

				$missing = $intention::getMissing($eStructure, $reading, $cElement, $ending, $implicit);

				if($missing !== NULL) {
					self::refuse($reading, $missing);
					return $reading;
				}

			}

			if(
				$reading['pending'] !== NULL and
				self::findObjects($cElement, $reading['pending'])->empty()
			) {

				// Le mot en cours de frappe derrière un nombre peut être son unité, que les compléments n'ont pas lue
				// tant que l'objet manquait (`$typingComplement`) : « pomme de 3 k » tape encore « kg » derrière un nom
				// que la liste propose sans lui, ou dont le refus dit qu'il manque (`getNameable()`). La phrase se relit
				// en donnant ce mot aux compléments.
				$wordsPending = self::split($reading['pending']);
				$wordTyping = array_pop($wordsPending);

				if(
					$typingNamed === FALSE and
					$typing !== NULL and
					array_key_exists($typing, $wordsLinked) and
					$wordTyping === $wordsLinked[$typing] and
					array_key_exists($typing - 1, $wordsLinked) and
					preg_match('/\p{L}/u', $wordsLinked[$typing - 1]) === 0 and
					$wordsPending !== [] and
					self::findObjects($intention::getNameable($cElement), implode(' ', $wordsPending))->notEmpty()
				) {
					return self::readText($eStructure, $text, $answers, $cElement, TRUE, $implicit);
				}

				// Le verbe d'une intention qui ne se devine pas peut appartenir au nom d'un objet qu'une autre lit sans
				// verbe, une action de Culture. Hors de Culture, ce nom se tape après son verbe : « temps vente directe
				// 1 h » (HN-B14, 25/10). Quand la phrase ne nomme aucun de ses objets, la lecture sans verbe dont
				// l'objet porte ce mot l'emporte, si elle lit tous les mots :
				// « vente Riom 10 », d'un client inactif, ne se lit pas en un temps sur l'action Vente qui refuse le
				// reste de la phrase. Lue sans verbe, la phrase ne porte que celui que la recherche lui prête (`search()`),
				// qui ne peut appartenir à aucun nom : la lecture sans verbe y est déjà faite.
				if($intention::isExplicit() and $implicit === FALSE) {

					$cElementImplicit = new \Collection();
					$readingImplicit = self::readImplicit($eStructure, $text, $answers, $cElementImplicit);

					if(
						$readingImplicit !== NULL and
						($readingImplicit['refusal']['reason'] ?? NULL) !== 'unclaimed' and
						$readingImplicit['named'] !== NULL and
						array_intersect($readingImplicit['named'], $intention::getWords()) !== []
					) {
						$cElement = $cElementImplicit;
						return $readingImplicit;
					}

				}

				// Une partie du nom de plusieurs objets, suivie du reste de la phrase, les fait proposer par la liste :
				// le choix de l'un garde la suite (HN-B33). La lecture sans verbe passe avant, qui lit tous les mots.
				$wordsAmbiguous = $intention::readAmbiguous($cElement, self::split($reading['pending']));

				if($wordsAmbiguous !== NULL) {
					$reading['pending'] = self::getPending($wordsAmbiguous);
					return $reading;
				}

				// Le refus cite les mots qu'aucun objet ne porte, comme celui d'un mot inconnu sans verbe.
				/** @var class-string<IntentionLib> $intention */
				self::refuse($reading, $intention::getMissing($eStructure, $reading, $cElement, $ending, $implicit) ?? ['reason' => 'object', 'value' => $reading['pending']]);

			}

			return $reading;

		}

		$intention::resolve($eStructure, $reading, $answers);

		// La phrase se relit sous le verbe de l'intention qui la reprend, à la place du sien, qui reste le mot tapé :
		// son jeton dit alors l'intention qui écrit. Une phrase sans verbe garde son refus, l'intention qui reprend
		// ne se devinant pas.
		if($reading['handover'] !== NULL and $implicit === FALSE and array_key_exists($reading['handover'], $intentions)) {

			// Le mot en cours de frappe reste en frappe, sauf le verbe, que la phrase relue ne tape plus.
			$typed = ($typing !== NULL and in_array($typing, $positionsVerb, TRUE) === FALSE);
			$text = $intentions[$reading['handover']]::getWords()[0].' '.implode(' ', array_diff_key($wordsVerb, array_flip($positionsVerb))).($typed ? '' : ' ');

			$readingHandover = self::readText($eStructure, $text, $answers, $cElement, $typingNamed);
			$readingHandover['verb'] = $reading['verb'];

			return $readingHandover;

		}

		if($reading['outcome'] === self::WRITE) {

			foreach($complements as $key => $complement) {

				if($complement::isComplete($reading['complements'][$key]) === FALSE) {
					$reading['confirmation'] = NULL;
					$reading['outcome'] = self::ASK;
					$reading['incomplete'] = $key;
					break;
				}

			}

		}

		// Un mot que personne n'a réclamé l'emporte sur tout ce que la résolution a décidé : la phrase
		// dit quelque chose que le champ ne comprend pas, rien ne doit s'écrire à sa place.
		if($reading['pending'] !== NULL and $intention::isSearching($reading) === FALSE) {
			self::refuse($reading, ['reason' => 'unclaimed', 'vocabulary' => self::getVocabulary($reading['intention'])]);
		}

		return $reading;

	}

	public static function getEmptyReading(): array {

		return [
			'intention' => NULL,
			// Les mots qui ont dit le verbe, tapés ou portés par son jeton, vides quand il se devine (`readImplicit()`).
			'verb' => [],
			'object' => NULL,
			'named' => NULL,
			// L'espèce qu'une intention lit après son objet, quand l'objet n'en dit pas (« temps amendement carotte »),
			// et les mots qui l'ont nommée.
			'plant' => new \plant\Plant(),
			'plantNamed' => [],
			'cultivation' => new \series\Cultivation(),
			'task' => new \series\Task(),
			'date' => \Clock::date(),
			// Le jour est celui de la case de récolte qui ouvre la saisie : les puces du jour ne le changent pas.
			'dateFixed' => FALSE,
			'mode' => self::ADD,
			'complements' => array_fill_keys(array_keys(EntrySetting::COMPLEMENTS), NULL),
			'complementsNamed' => array_fill_keys(array_keys(EntrySetting::COMPLEMENTS), []),
			// Le complément encore en frappe qui retient une phrase sinon complète : c'est lui qu'elle attend.
			'incomplete' => NULL,
			'lines' => [],
			'couple' => NULL,
			// Les puces qui précisent ce que la phrase attend, de la question qu'elle pose à la ligne qui écrit :
			// les séries et les unités d'une récolte, les jours de la semaine, les pas de la durée d'un temps et les
			// durées d'un nombre tapé sans son mot (`DurationComplementLib::getChoices()`).
			'cCultivation' => new \Collection(),
			'units' => [],
			'days' => [],
			'steps' => [],
			'choices' => [],
			// La personne dont l'écriture pose le temps, vide tant que la lecture ne le sait pas, et celles que les puces
			// « Par » proposent, repliées au téléphone ou non (`TimeIntentionLib::resolveUser()`).
			'eUser' => new \user\User(),
			'cUser' => new \Collection(),
			'usersFolded' => FALSE,
			// Ce que la liste propose de nouveau d'après l'objet de l'écriture précédente (`IntentionLib::getAgain()`).
			'cAgain' => new \Collection(),
			// Le jour vient du jeton que l'écriture précédente a laissé, sans que la phrase le redise.
			'dateKept' => FALSE,
			'question' => NULL,
			'confirmation' => NULL,
			// Ce que la phrase a déjà validé, qu'une intention montre à côté de sa liste (`IntentionUi::getReceipt()`).
			'receipt' => NULL,
			'outcome' => self::ASK,
			'pending' => NULL,
			'typing' => NULL,
			'typingPrefix' => FALSE,
			'blank' => TRUE,
			'refusal' => NULL,
			// L'intention qui reprend la phrase que celle-ci refuse, et l'écrit à sa place (`readText()`).
			'handover' => NULL,
			// Les lectures sans verbe que la précédence a écartées sur le même objet, et qui ont encore quelque chose
			// à écrire, par intention (`readImplicit()`).
			'discarded' => array_fill_keys(array_keys(EntrySetting::INTENTIONS), NULL),
		];

	}

	/**
	 * Les mots d'une phrase, sans accent et en minuscules, un nombre collé à son unité décollé
	 * (« 12kg »), comme celui collé derrière un mot d'au moins trois lettres (« radis4 »), l'élision détachée
	 * (« d'ail »). Un mot plus court garde son nombre : « s43 », « t80 » ou « b2 » sont des noms. Les symboles
	 * qu'un clavier ne tape pas, un emoji et ses modificateurs, ne sont pas des mots : « RH 💡 » se nomme « rh »
	 * (HN-B14). Un nom fait d'eux seuls n'a aucun mot, et `IntentionLib::readName()` ne le lit jamais.
	 */
	public static function split(string $text): array {

		$text = mb_strtolower($text);
		$text = \Normalizer::normalize($text, \Normalizer::FORM_D);
		$text = preg_replace('/\p{Mn}/u', '', $text);
		$text = preg_replace('/[\p{So}\p{Sk}\p{Cf}]/u', ' ', $text);
		$text = str_replace(['’', '‘'], '\'', $text);
		$text = preg_replace('/\bd\'/u', 'd\' ', $text);
		$text = preg_replace('/([0-9])([a-z])/u', '$1 $2', $text);
		$text = preg_replace('/(\p{L}{3,})([0-9])/u', '$1 $2', $text);

		$words = preg_split('/\s+/u', trim($text), flags: PREG_SPLIT_NO_EMPTY);

		return $words;

	}

	/**
	 * La position du mot en cours de frappe : le dernier, tant que la phrase ne se termine pas par
	 * une espace.
	 */
	public static function getTyping(string $text, array $words): ?int {

		if($words === [] or preg_match('/\s$/u', $text) === 1) {
			return NULL;
		}

		return array_key_last($words);

	}

	/**
	 * Les compléments d'une intention, dans l'ordre du registre : ceux qui s'accrochent à elle, et ceux
	 * qu'elle dit lire (`IntentionLib::getComplements()`).
	 */
	public static function getComplements(string $intention): array {

		$complementsRead = self::getIntentions()[$intention]::getComplements();

		/** @var class-string<ComplementLib> $complement */
		return array_filter(
			EntrySetting::COMPLEMENTS,
			fn(string $complement, string $key) => (in_array($intention, $complement::getIntentions(), TRUE) or in_array($key, $complementsRead, TRUE)),
			ARRAY_FILTER_USE_BOTH
		);

	}

	/**
	 * Les objets dont le nom commence par les mots en attente, ou dont un des mots les commence :
	 * « courg » trouve Courgette, « terre » trouve Pomme de terre, et « tomate cerise » trouve Tomates Tomate
	 * cerise barquette, le nom d'une déclinaison précédé de celui de son produit. `$start` ne garde que les premiers.
	 * `$finished` dit le dernier mot fini, suivi d'une espace : il ne se continue plus que par d'autres mots,
	 * « pomme␠ » trouve Pomme de terre, « courge␠ » ne trouve plus Courgette. Le trait d'union sépare alors
	 * aussi les mots du nom : « céleri␠ » trouve encore Céleri-rave.
	 *
	 * La lecture retire les liaisons des mots en attente, sauf du mot en frappe, qui peut commencer un nom
	 * (`readText()`) : un nom se compare donc aussi sans les siennes, « pomme t » et « pommes terre cons » trouvent
	 * Pomme de terre et Pommes de terre Conservation (HN-B67). La recherche garde les siennes : « des » commence
	 * Désherbage, et « pomme de » ne trouve pas Pomme d'api.
	 */
	public static function findObjects(\Collection $cElement, ?string $pending, bool $start = FALSE, bool $finished = FALSE): \Collection {

		if($pending === NULL) {
			return $cElement;
		}

		$ending = ($finished ? ' ' : '');
		$search = implode(' ', self::split($pending)).$ending;

		return $cElement->find(function(\Element $eElement) use($search, $start, $finished, $ending) {

			$wordsName = self::split($finished ? str_replace('-', ' ', $eElement['name']) : $eElement['name']);

			// Le nom tel qu'écrit, puis sans ses liaisons.
			foreach([$wordsName, array_values(self::withoutLinks($wordsName))] as $words) {

				foreach(($start ? [0] : array_keys($words)) as $position) {
					if(str_starts_with(implode(' ', array_slice($words, $position)).$ending, $search)) {
						return TRUE;
					}
				}

			}

			return FALSE;

		});

	}

	/**
	 * Les objets dont le nom est proche des mots en attente, quand une faute de frappe les écarte de `findObjects()` :
	 * chaque mot commence un mot du nom, ou s'en écarte d'une lettre, de deux à partir de sept lettres, entier ou sur
	 * son début, le mot en frappe n'étant qu'un début (« courgete », « desherbag »). Un mot de moins de quatre lettres
	 * ne se rapproche de rien : une lettre y fait un autre mot. Ces noms se proposent, et ne se choisissent jamais
	 * seuls (décidé le 2026-11-03).
	 *
	 * Le rapprochement des produits d'un import de ventes compte aussi les lettres (`Mapping.l.php`), sur des mots
	 * entiers seulement et par `levenshtein()`, une inversion y valant deux : un fichier importé n'est pas tapé au fil
	 * de la frappe.
	 */
	public static function findClose(\Collection $cElement, ?string $pending): \Collection {

		if($pending === NULL) {
			return new \Collection();
		}

		// Le tiret se lit comme une espace des deux côtés : « celri-rave » se rapproche de Céleri-rave mot à mot.
		$words = self::split(str_replace('-', ' ', $pending));
		$distances = [];

		foreach($cElement as $key => $eElement) {

			$wordsName = self::split(str_replace('-', ' ', $eElement['name']));
			$distance = 0;

			foreach($words as $word) {

				$distanceWord = self::getDistance($word, $wordsName);

				if($distanceWord === NULL) {
					continue 2;
				}

				$distance += $distanceWord;

			}

			if($distance > 0) {
				$distances[$key] = $distance;
			}

		}

		// Le plus proche en tête, l'ordre de la liste entre noms aussi proches : la première suggestion est celle que
		// l'œil prend, même si Entrée ne la choisit pas (`EntryUi::getCloseResults()`).
		asort($distances);

		$cElementClose = new \Collection();

		foreach(array_keys($distances) as $key) {
			$cElementClose[$key] = $cElement[$key];
		}

		return $cElementClose;

	}

	/**
	 * Les noms proches que la liste montre : l'intention les borne (`IntentionLib::getShownClose()`), puis ils reprennent
	 * l'ordre de `findClose()`, du plus proche au plus loin, que son rangement par usage aurait défait.
	 *
	 * @param class-string<IntentionLib> $intention
	 */
	public static function getShownClose(string $intention, \structure\Structure $eStructure, array $reading, \Collection $cElementClose): \Collection {

		$positions = array_flip($cElementClose->getKeys());

		$cElementShown = $intention::getShownClose($eStructure, $reading, $cElementClose);
		$cElementShown->uksort(fn($key1, $key2) => $positions[$key1] <=> $positions[$key2]);

		return $cElementShown;

	}

	/**
	 * Le nombre de lettres qui séparent un mot du mot du nom qui lui ressemble le plus, 0 s'il en commence un, `NULL`
	 * au-delà de ce que `findClose()` admet.
	 */
	private static function getDistance(string $word, array $wordsName): ?int {

		$length = mb_strlen($word);
		$admitted = ($length >= 7) ? 2 : (($length >= 4) ? 1 : 0);
		$distance = NULL;

		foreach($wordsName as $name) {

			if(str_starts_with($name, $word)) {
				return 0;
			}

			$nameDistance = min(self::countTypos($word, $name, $admitted), self::countTypos($word, mb_substr($name, 0, $length), $admitted));

			if($nameDistance <= $admitted) {
				$distance = min($distance ?? $nameDistance, $nameDistance);
			}

		}

		return $distance;

	}

	/**
	 * Les fautes de frappe qui séparent deux mots, lettre à lettre : une lettre en trop, en moins ou changée, et deux
	 * lettres voisines inversées (« slaade »), qui ne sont qu'un seul geste du doigt. `levenshtein()` compte les octets
	 * et compte l'inversion pour deux.
	 *
	 * Au-delà de `$admitted`, le compte exact n'intéresse personne : `levenshtein()`, en C, écarte d'abord les mots
	 * trop loin, une inversion de lettres d'un octet ne lui coûtant que deux, et le compte lettre à lettre ne se fait
	 * que sur ceux qui restent. Il rend alors `$admitted + 1`. Deux lettres de plusieurs octets inversées lui coûtent
	 * davantage, mais `split()` n'en laisse que œ, æ, ø et ß, que le français ne met jamais côte à côte.
	 */
	private static function countTypos(string $word1, string $word2, int $admitted): int {

		if(levenshtein($word1, $word2) > 2 * $admitted) {
			return $admitted + 1;
		}

		$letters1 = mb_str_split($word1);
		$letters2 = mb_str_split($word2);
		$length1 = count($letters1);
		$length2 = count($letters2);

		$typos = [];

		for($i = 0; $i <= $length1; $i++) {
			$typos[$i][0] = $i;
		}

		for($j = 0; $j <= $length2; $j++) {
			$typos[0][$j] = $j;
		}

		for($i = 1; $i <= $length1; $i++) {

			for($j = 1; $j <= $length2; $j++) {

				$changed = ($letters1[$i - 1] === $letters2[$j - 1]) ? 0 : 1;

				$typos[$i][$j] = min($typos[$i - 1][$j] + 1, $typos[$i][$j - 1] + 1, $typos[$i - 1][$j - 1] + $changed);

				if(
					$i > 1 and $j > 1 and
					$letters1[$i - 1] === $letters2[$j - 2] and
					$letters1[$i - 2] === $letters2[$j - 1]
				) {
					$typos[$i][$j] = min($typos[$i][$j], $typos[$i - 2][$j - 2] + 1);
				}

			}

		}

		return $typos[$length1][$length2];

	}

	/**
	 * La fin du mot en cours de frappe, quand tous les objets proposés le continuent de la même façon :
	 * « fertili » devant « Fertilisation courgette » et « Fertilisation laitue » se complète en
	 * « fertilisation », pour passer au mot suivant. Rien quand ils divergent, ni tant qu'aucun objet
	 * n'est cherché. `$cElement` arrive filtré par les mots en attente (`findObjects()`).
	 *
	 * Rend le mot tel que le nom l'écrit (`word`) et ce qu'il reste à en taper (`suffix`).
	 */
	public static function getCompletion(string $text, array $reading, \Collection $cElement): ?array {

		if(
			$reading['intention'] === NULL or
			$reading['refusal'] !== NULL or
			$reading['object']->notEmpty() or
			$reading['pending'] === NULL
		) {
			return NULL;
		}

		$words = self::split($text);
		$typing = self::getTyping($text, $words);
		$search = self::split($reading['pending']);

		// Le mot en frappe a pu être lu par un complément (« 1 » de « laitue 1 ») : il n'est plus à compléter.
		if($typing === NULL or end($search) !== $words[$typing]) {
			return NULL;
		}

		/** @var class-string<IntentionLib> $intention */
		$intention = self::getIntentions()[$reading['intention']];

		// Une copie : `getListed()` peut rendre la collection reçue, que l'ajout modifierait, et un `clone` en partagerait
		// le stockage.
		$cElementCompleted = $intention::getListed($cElement)->find();
		$cElementCompleted->appendCollection(self::findObjects($intention::getTyped($cElement), $reading['pending'], start: TRUE));

		$completions = [];

		foreach($cElementCompleted as $eElement) {
			$completions[] = self::getWordCompletion($eElement['name'], $search);
		}

		$completions = array_values(array_unique($completions, SORT_REGULAR));

		if(count($completions) !== 1) {
			return NULL;
		}

		return $completions[0];

	}

	/**
	 * Ce que la phrase attend à la suite de la frappe, quand un complément le dit (`ComplementLib::getHint()`) :
	 * le premier qui a quelque chose à montrer, dans l'ordre du registre, nommé par sa clé (`complement`).
	 */
	public static function getHint(string $text, array $reading): ?array {

		if($reading['intention'] === NULL) {
			return NULL;
		}

		foreach(self::getComplements($reading['intention']) as $key => $complement) {

			/** @var class-string<ComplementLib> $complement */
			$hint = $complement::getHint($text, $reading);

			if($hint !== NULL) {
				return ['complement' => $key] + $hint;
			}

		}

		return NULL;

	}

	/**
	 * Le mot du nom que le dernier mot en attente commence, et ce qu'il en reste à taper. `NULL` quand ce
	 * mot est déjà entier, ou quand `split()` le coupe (« 12kg ») : sa fin ne se retrouve plus à la même
	 * place dans le nom écrit.
	 */
	private static function getWordCompletion(string $name, array $search): ?array {

		$words = [];
		$written = [];

		foreach(preg_split('/\s+/u', $name, flags: PREG_SPLIT_NO_EMPTY) as $word) {

			$pieces = self::split($word);

			foreach($pieces as $piece) {
				$words[] = $piece;
				$written[] = (count($pieces) === 1) ? $word : NULL;
			}

		}

		$typed = end($search);
		$position = count($search) - 1;

		// Un mot à l'intérieur du nom (« te » dans « Pomme de terre ») le fait proposer, mais complété, il
		// ferait une phrase que la lecture ne lit pas : seul le début du nom se complète.
		if(
			str_starts_with(implode(' ', $words), implode(' ', $search)) === FALSE or
			$written[$position] === NULL or
			$words[$position] === $typed
		) {
			return NULL;
		}

		// Sans accent ni majuscule, un mot que `split()` ne coupe pas garde ses lettres une à une : la fin
		// tapée se lit à la même place dans le mot écrit.
		return [
			'word' => $written[$position],
			'suffix' => mb_strtolower(mb_substr($written[$position], mb_strlen($typed))),
		];

	}

	/**
	 * Les intentions permises dont un mot commence par les mots en attente : « rec » propose la récolte.
	 */
	public static function findIntentions(\structure\Structure $eStructure, ?string $pending): array {

		$search = ($pending === NULL) ? '' : implode(' ', self::split($pending));

		return array_keys(array_filter(
			self::getAllowed($eStructure),
			function(string $intention) use($search) {

				/** @var class-string<IntentionLib> $intention */
				foreach($intention::getWords() as $word) {
					if(str_starts_with($word, $search)) {
						return TRUE;
					}
				}

				return FALSE;

			}
		));

	}

	/**
	 * Le vocabulaire des compléments d'une intention, par clé de complément, pour dire ce que le
	 * champ comprend quand il refuse un mot.
	 */
	public static function getVocabulary(string $intention): array {

		$vocabulary = [];

		foreach(self::getComplements($intention) as $key => $complement) {

			$words = $complement::getVocabulary();

			if($words !== NULL) {
				$vocabulary[$key] = $words;
			}

		}

		return $vocabulary;

	}

	/**
	 * Pose l'unique question de la saisie.
	 *
	 * ⚠️ Une saisie ne pose qu'une question : la seconde lève, au lieu d'écraser la première. Deux
	 * compléments qui en voudraient chacun une (la culture et, plus tard, le poids d'une caisse)
	 * doivent être départagés par l'intention, pas par l'ordre d'appel.
	 */
	public static function ask(array &$reading, array $question): void {

		if($reading['question'] !== NULL) {
			throw new \Exception('A reading asks one question at most');
		}

		$reading['question'] = $question;
		$reading['outcome'] = self::ASK;

	}

	public static function refuse(array &$reading, array $refusal): void {

		$reading['refusal'] = $refusal;
		$reading['outcome'] = self::REFUSE;

	}

	/**
	 * Écrit une lecture complète.
	 *
	 * Tout ce qui peut échouer à la validation est préparé et validé avant la transaction, qui n'écrit
	 * donc que ce qui a déjà été accepté (`EntryAtomicity.t.php`).
	 */
	public static function write(\structure\Structure $eStructure, array &$reading): void {

		if($reading['outcome'] !== self::WRITE) {
			throw new \Exception('Only a complete reading can be written');
		}

		// La lecture ne pose que les intentions permises : une autre dit une lecture faite ailleurs.
		/** @var class-string<IntentionLib> $intention */
		$intention = self::getAllowed($eStructure)[$reading['intention']] ?? throw new \Exception('The reading of a forbidden intention can not be written');

		$fw = new \FailWatch();

		$intention::prepare($eStructure, $reading);

		$fw->validate();

		$model = $intention::getModel();

		$model->beginTransaction();

			$intention::write($eStructure, $reading);

			foreach(self::getComplements($reading['intention']) as $complement) {
				$complement::afterWrite($eStructure, $reading);
			}

		$model->commit();

		$intention::afterCommit($eStructure, $reading);

	}

	/**
	 * Ce que l'annulation d'une saisie défera, lu par l'intention qui a posé le ticket
	 * (`IntentionLib::getCancellation()`). Tout ce qui peut échouer est contrôlé ici, hors transaction,
	 * comme pour l'écriture.
	 */
	public static function prepareCancel(\structure\Structure $eStructure, string $intention, ?string $ticket): array {

		/** @var class-string<IntentionLib> $class */
		$class = self::getAllowed($eStructure)[$intention] ?? throw new \Exception('A forbidden intention can not be cancelled');

		$fw = new \FailWatch();

		$cancellation = ($ticket === NULL) ? NULL : $class::getCancellation($eStructure, $ticket);

		if($cancellation === NULL) {
			throw new \FailAction($class::getCancelFail());
		}

		$fw->validate();

		return $cancellation;

	}

	/**
	 * Annule ce que `prepareCancel()` a lu. Le seul refus qui reste dans la transaction, une autre
	 * annulation qui a devancé celle-ci, ne s'y lève qu'une fois la transaction refermée : rien n'a été
	 * écrit, et un `rollBack()` viderait aussi les transactions de l'appelant.
	 */
	public static function cancel(\structure\Structure $eStructure, string $intention, array $cancellation): void {

		/** @var class-string<IntentionLib> $class */
		$class = self::getAllowed($eStructure)[$intention] ?? throw new \Exception('A forbidden intention can not be cancelled');

		$model = $class::getModel();

		$model->beginTransaction();

			$cancelled = $class::cancel($cancellation);

		$model->commit();

		if($cancelled === FALSE) {
			throw new \FailAction($class::getCancelFail());
		}

		$class::afterCancel($eStructure, $cancellation);

	}

	/**
	 * @param class-string<IntentionLib> $intention
	 */
	private static function getObjects(\structure\Structure $eStructure, string $intention, array $reading, bool $implicit, \Collection $cElementRead = new \Collection()): \Collection {

		$cElement = $intention::getObjects($eStructure, $reading, $cElementRead);

		if($implicit === FALSE) {
			return $cElement;
		}

		// Filtrée en place, et non par `find()` : la liste porte aussi ce que l'intention y a lu pour tous ses objets
		// (les cultures de la récolte, `getProperty()`), qu'une collection neuve perdrait. Un `clone` partagerait son
		// stockage : l'intention qui garde sa liste pour la lecture suivante en rend une copie
		// (`TimeIntentionLib::getObjects()`).
		return $cElement->filter(fn(\Element $eElement) => $intention::isImplicit($eElement, $reading));

	}

	/**
	 * Une phrase sans verbe (« courgette 12 kg », le champ du menu n'en pose pas) se lit avec celui de
	 * l'intention dont elle nomme l'objet, ou en commence le nom : c'est la lecture de la même phrase
	 * précédée du verbe, par tout le chemin de `readText()`.
	 *
	 * Deux intentions peuvent la lire : « désherbage carotte 2 h » nomme une intervention de désherbage, et
	 * aussi la carotte qu'on récolte, « désherbage » restant alors un mot que personne ne lit. La lecture qui
	 * comprend le plus de la phrase l'emporte (`getImplicitRank()`). Si aucune intention ne la lit, ou si
	 * plusieurs la lisent aussi bien, le verbe ne se devine pas et le champ le demande.
	 */
	private static function readImplicit(\structure\Structure $eStructure, string $text, array $answers, \Collection &$cElement, array &$readingsRead = []): ?array {

		$readings = [];
		$missing = [];

		foreach(self::getAllowed($eStructure) as $key => $intention) {

			/** @var class-string<IntentionLib> $intention */
			if($intention::isExplicit()) {
				continue;
			}

			$cElementIntention = new \Collection();
			$reading = self::readText($eStructure, $intention::getWords()[0].' '.$text, $answers, $cElementIntention, FALSE, TRUE);

			$readingsRead[$key] = [$reading, $cElementIntention];

			$rank = self::getImplicitRank($reading, $intention::getListed($cElementIntention), $intention::getTyped($cElementIntention));

			if($rank > 0) {
				$readings[$rank][] = [$reading, $cElementIntention, $intention, $key];
			} else if($reading['refusal'] !== NULL and $reading['refusal']['reason'] !== 'object') {
				$missing[] = [$reading, $cElementIntention];
			}

		}

		// Aucune intention ne lit la phrase, mais l'une y trouve un objet qu'elle écarte (`IntentionLib::getMissing()`) :
		// son refus dit ce qui manque, plutôt qu'une liste vide. Deux qui en trouvent chacune un ne disent pas lequel.
		if($readings === []) {

			if(count($missing) !== 1) {
				return NULL;
			}

			[$reading, $cElement] = $missing[0];
			$reading['verb'] = [];

			// Le verbe choisi sous le refus se pose devant la phrase, qui reste entière dans le champ.
			$reading['pending'] = NULL;

			return $reading;

		}

		$rank = max(array_keys($readings));
		$best = $readings[$rank];

		// Deux objets nommés, chacun avec des mots de reste : celle qui en laisse le moins a lu le plus de la
		// phrase. « fertilisation laitue 1 h blabla » ne laisse que « blabla » au temps, et « fertilisation
		// blabla » à la récolte de laitue.
		if($rank === 3 and count($best) > 1) {

			$counts = array_map(fn(array $entry) => count(self::split($entry[0]['pending'])), $best);
			$fewest = array_keys($counts, min($counts), TRUE);

			$best = array_map(fn(int $position) => $best[$position], $fewest);

		}

		// La coche et le temps lisent la même intervention : ce qu'elles y trouvent les départage
		// (`IntentionLib::getImplicitPrecedence()`). Deux objets différents, une espèce et une intervention, restent
		// une phrase dont le verbe ne se devine pas, même nommés par les mêmes mots. Sans objet encore, pendant la
		// frappe, elles proposent la même liste (`DoneIntentionLib::getObjects()`) : c'est encore la même lecture.
		if(
			count($best) > 1 and
			count(array_unique(array_map(fn(array $entry) => self::getObjectKey($entry[0]['object']), $best))) === 1
		) {

			$precedences = array_map(fn(array $entry) => $entry[2]::getImplicitPrecedence($entry[0]), $best);
			$highest = array_keys($precedences, max($precedences), TRUE);

			$discarded = array_diff_key($best, array_flip($highest));
			$best = array_map(fn(int $position) => $best[$position], $highest);

		} else {
			$discarded = [];
		}

		if(count($best) !== 1) {
			return NULL;
		}

		[$reading, $cElement] = $best[0];

		// Le verbe qui a servi à lire la phrase n'a pas été tapé.
		$reading['verb'] = [];

		// Ce que la précédence a écarté sur le même objet, et qui a encore quelque chose à écrire, reste lisible
		// par l'écran de la gagnante : le temps y propose la coche de la même phrase (`TimeIntentionUi::getResults()`).
		foreach($discarded as [$readingDiscarded, , $intention, $key]) {

			if($intention::isOffered($readingDiscarded)) {
				$reading['discarded'][$key] = $readingDiscarded;
			}

		}

		return $reading;

	}

	/**
	 * Ce que la phrase sans verbe trouve chez les intentions que le champ vide interroge (`IntentionLib::isSearched()`) :
	 * les objets dont la frappe commence le nom (`findObjects()`), et ce qu'une intention cherche en plus d'eux (les
	 * produits de la vente, `IntentionLib::getSearchedLines()`). Un client ou un produit se trouve ainsi sans verbe,
	 * alors que la vente ne se devine pas (`IntentionLib::isExplicit()`). Chaque
	 * intention cherche dans sa lecture de la phrase, que `readImplicit()` a déjà faite (`$readings`), avec ses
	 * compléments lus : « carotte 2 kg » cherche « carotte ». L'intention que la phrase a prise n'y revient pas, son
	 * écran proposant déjà ses objets. Qu'elle y ait nommé un objet n'arrête pas les autres : « courges et pot » lit la
	 * récolte de la courge et trouve aussi les produits Courges et potimarrons de la vente.
	 *
	 * Quand rien ne répond à la frappe, ni verbe ni objet, les noms proches prennent la place (`findClose()`, `close`).
	 *
	 * Rend une famille par intention qui trouve quelque chose : sa lecture, que son écran rend, ses objets trouvés
	 * (`cElement`) et ce qu'elle cherche en plus (`cElementSearched`).
	 */
	public static function search(\structure\Structure $eStructure, string $text, array $answers, array $reading, array $readings): array {

		$search = ['families' => [], 'close' => FALSE];

		if(
			$reading['blank'] or
			$reading['verb'] !== [] or
			$answers['cell'] !== NULL
		) {
			return $search;
		}

		$found = [];
		$close = [];

		foreach(self::getAllowed($eStructure) as $key => $intention) {

			/** @var class-string<IntentionLib> $intention */
			if($intention::isSearched() === FALSE) {
				continue;
			}

			// L'intention que la phrase ne lit pas sans verbe (`readImplicit()`) la lit ici sous le sien.
			if(array_key_exists($key, $readings) === FALSE) {
				$cElementIntention = new \Collection();
				$readings[$key] = [self::readText($eStructure, $intention::getWords()[0].' '.$text, $answers, $cElementIntention, FALSE, TRUE), $cElementIntention];
			}

			[$readingIntention, $cElementIntention] = $readings[$key];

			if($readingIntention['object']->notEmpty() or $readingIntention['pending'] === NULL) {
				continue;
			}

			$cElementSearched = $intention::getSearchedLines($eStructure);

			$family = [
				'intention' => $key,
				'reading' => $readingIntention,
				'cElement' => self::findObjects($cElementIntention, $readingIntention['pending']),
				'cElementSearched' => self::findObjects($cElementSearched, $readingIntention['pending']),
			];

			if($family['cElement']->notEmpty() or $family['cElementSearched']->notEmpty()) {

				if($key !== $reading['intention']) {
					$family['cElement'] = $intention::getShown($eStructure, $readingIntention, $family['cElement']);
					$family['cElementSearched'] = $family['cElementSearched']->slice(0, min(EntrySetting::SEARCHED, $family['cElementSearched']->count()), preserveKeys: TRUE);
					$found[] = $family;
				}

				continue;

			}

			// Les noms proches ne se montrent que sans intention lue (plus bas) : sous une intention, ils ne se cherchent
			// pas, et la frappe qui suit un objet nommé ne paie pas ce rapprochement lettre à lettre.
			if($reading['intention'] !== NULL) {
				continue;
			}

			$family['cElement'] = self::getShownClose($intention, $eStructure, $readingIntention, self::findClose($cElementIntention, $readingIntention['pending']));
			$family['cElementSearched'] = self::findClose($cElementSearched, $readingIntention['pending']);

			if($family['cElement']->notEmpty() or $family['cElementSearched']->notEmpty()) {
				$family['cElementSearched'] = $family['cElementSearched']->slice(0, min(EntrySetting::SEARCHED, $family['cElementSearched']->count()), preserveKeys: TRUE);
				$close[] = $family;
			}

		}

		// Un objet trouvé, ici ou par l'intention que la phrase a prise, ou un verbe que la frappe commence : la faute
		// n'est pas sûre, et les noms proches se tairaient sous ce qui répond.
		$verb = ($reading['intention'] === NULL and $reading['pending'] !== NULL and self::findIntentions($eStructure, $reading['pending']) !== []);

		if($found === [] and $reading['intention'] === NULL and $verb === FALSE) {
			$search['families'] = $close;
			$search['close'] = ($close !== []);
		} else {
			$search['families'] = $found;
		}

		return $search;

	}

	/**
	 * Les mots d'une phrase sans verbe qu'aucun complément d'une intention permise ne prend (un jour, une quantité,
	 * une durée), par position. Sans intention permise, aucun.
	 */
	private static function getUnclaimed(\structure\Structure $eStructure, array $words, ?int $typing): array {

		$wordsUnclaimed = $words;

		foreach(array_keys(self::getAllowed($eStructure)) as $intention) {

			$wordsIntention = $words;

			foreach(self::getComplements($intention) as $complement) {
				$value = NULL;
				/** @var class-string<ComplementLib> $complement */
				$complement::read($wordsIntention, $value, $typing, $intention);
			}

			$wordsUnclaimed = array_intersect_key($wordsUnclaimed, $wordsIntention);

		}

		return $wordsUnclaimed;

	}

	/**
	 * Le premier des mots qu'aucun complément ne prend (`getUnclaimed()`), quand il est fini, que le verbe d'aucune
	 * intention ne commence par lui et qu'il n'est un mot d'aucun objet qu'elle connaît (`IntentionLib::getKnown()`),
	 * au singulier ou au pluriel : la saisie ne connaît pas ce mot. Fini, il se compare aux mots entiers des noms,
	 * « lait » n'étant pas Laitue.
	 * `NULL` sinon, et tant que le seul mot est en frappe, il peut encore commencer un nom.
	 */
	private static function readUnknown(\structure\Structure $eStructure, array $reading, array $wordsUnclaimed, ?int $typing): ?string {

		$intentions = self::getAllowed($eStructure);
		$position = array_key_first($wordsUnclaimed);

		// Sans intention à écrire, la saisie ne lit aucun mot et n'a rien à en dire.
		if($intentions === [] or $position === NULL or $position === $typing) {
			return NULL;
		}

		$word = $wordsUnclaimed[$position];

		if(self::findIntentions($eStructure, $word) !== []) {
			return NULL;
		}

		foreach($intentions as $intention) {

			/** @var class-string<IntentionLib> $intention */
			$eElementNamed = $intention::getKnown($eStructure, $reading)->find(function(\Element $eElement) use($word) {

				foreach(self::split($eElement['name']) as $name) {
					if(in_array($word, [$name, $name.'s', $name.'x'], TRUE)) {
						return TRUE;
					}
				}

				return FALSE;

			}, limit: 1);

			if($eElementNamed->notEmpty()) {
				return NULL;
			}

		}

		return $word;

	}

	/**
	 * L'objet d'une lecture, par sa classe et son id : celui d'une intervention du temps et celui de la coche, lus
	 * dans la même liste (`DoneIntentionLib::getObjects()`), sont le même.
	 */
	private static function getObjectKey(\Element $eElement): string {
		return $eElement->empty() ? '' : $eElement::class.'-'.$eElement['id'];
	}

	/**
	 * Ce qu'une intention comprend d'une phrase sans verbe, du mieux au moins bien : son objet nommé sans mot de
	 * reste (4), nommé avec un mot que personne ne lit (3), le début du nom d'un de ses objets (2), le début d'un
	 * mot à l'intérieur d'un nom (1, « carotte » dans « Désherbage carotte »), rien (0). En frappe, « car »
	 * commence Carotte avant de se trouver dans « Désherbage carotte » : la récolte garde la phrase. Le début du
	 * nom d'un objet que l'écran ne propose qu'à la frappe (`getTyped()`, « semi » pour l'action Semis direct) vaut
	 * 1 : une espèce qui commence de même garde la phrase à la récolte. Une phrase dont les compléments ont pris tous
	 * les mots (« hier », « 3 kg ») ne nomme rien : elle ne commence aucun nom, et son verbe ne se devine pas.
	 */
	private static function getImplicitRank(array $reading, \Collection $cElement, \Collection $cElementTyped): int {

		if($reading['object']->notEmpty()) {
			return ($reading['pending'] === NULL) ? 4 : 3;
		}

		if($reading['pending'] === NULL) {
			return 0;
		}

		if(self::findObjects($cElement, $reading['pending'], start: TRUE)->notEmpty()) {
			return 2;
		}

		return (
			self::findObjects($cElement, $reading['pending'])->notEmpty() or
			self::findObjects($cElementTyped, $reading['pending'], start: TRUE)->notEmpty()
		) ? 1 : 0;

	}

	private static function readIntention(array $intentions, array &$words): ?string {

		foreach($words as $position => $word) {

			foreach($intentions as $key => $intention) {

				/** @var class-string<IntentionLib> $intention */
				if(in_array($word, $intention::getWords(), TRUE)) {
					unset($words[$position]);
					return $key;
				}

			}

		}

		return NULL;

	}

	/**
	 * Les mots, sans ceux qui disent le verbe d'une intention.
	 */
	private static function withoutVerbs(array $intentions, array $words): array {

		$verbs = [];

		foreach($intentions as $intention) {
			/** @var class-string<IntentionLib> $intention */
			$verbs = array_merge($verbs, $intention::getWords());
		}

		return array_filter($words, fn(string $word) => in_array($word, $verbs, TRUE) === FALSE);

	}

	/**
	 * Les compléments lisent la phrase l'un après l'autre, chacun prenant ses mots, et la lecture garde ceux
	 * que chacun a pris (`complementsNamed`).
	 */
	private static function readComplements(array &$reading, array &$words, array $complements, ?int $typing, array $links): void {

		foreach($complements as $key => $complement) {

			/** @var class-string<ComplementLib> $complement */
			$wordsBefore = $words;

			$complement::read($words, $reading['complements'][$key], $typing, $reading['intention'], $links);

			$reading['complementsNamed'][$key] = array_values(array_diff_key($wordsBefore, $words));

		}

	}

	/**
	 * Le mot en cours de frappe n'est-il lu par un complément que comme le début d'un mot (« k », « p »), et
	 * non comme un mot entier (« kg », « 4 ») ? Le champ ne pose alors pas d'espace derrière lui quand un choix
	 * réécrit la phrase : elle en ferait un mot fini, qu'aucun complément ne lirait plus. Les compléments se
	 * relisent sur les mêmes mots, le mot tenu pour fini ; leur lecture ne dépend que des mots et du jour.
	 */
	private static function isTypingPrefix(array $words, array $wordsLeft, ?int $typing, array $complements, string $intention, array $links): bool {

		if($typing === NULL or array_key_exists($typing, $wordsLeft)) {
			return FALSE;
		}

		foreach($complements as $complement) {
			/** @var class-string<ComplementLib> $complement */
			$value = NULL;
			$complement::read($words, $value, NULL, $intention, $links);
		}

		return array_key_exists($typing, $words);

	}

	public static function withoutLinks(array $words): array {
		return array_filter($words, fn(string $word) => in_array($word, EntrySetting::LINKS, TRUE) === FALSE);
	}

	private static function getPending(array $words): ?string {

		return ($words === []) ? NULL : implode(' ', $words);

	}

	/**
	 * Les mots que les compléments laissent, et parmi les liaisons celles qui peuvent encore dire un nom. Une
	 * intention qui lit elle-même le reste une fois son objet nommé (`IntentionLib::readsRest()`) y cherche les
	 * siens, et les reçoit toutes : derrière un nom entier, une liaison peut en continuer un plus long (« pomme de
	 * 3 », `IntentionLib::isContinued()`). Tant que l'objet manque, les mots cherchent son nom, et une liaison n'y
	 * revient que derrière le nom entier d'un objet qu'elle continue : « pomme de 3 kg » ne propose que Pomme de
	 * terre, quand « chou de b » cherche aussi Chou blanc, aucun objet ne s'appelant Chou. Une liaison devant une
	 * date est celle de la date (« du 30/10 ») : elle ne continue aucun nom, et ne revient pas.
	 *
	 * @param class-string<IntentionLib> $intention
	 */
	private static function getPendingRead(string $intention, array $reading, \Collection $cElement, array $wordsRead, array $words, array $links, ?int $typing): ?string {

		if($links === [] or ($reading['object']->notEmpty() and $intention::readsRest() === FALSE)) {
			return self::getPending($words);
		}

		$guess = ($intention::readsRest() === FALSE);
		$wordsAfter = fn(int $position) => array_filter($wordsRead, fn(int $positionRead) => $positionRead > $position, ARRAY_FILTER_USE_KEY);

		$linksKept = array_filter($links, fn(int $position) => DateComplementLib::startsAt($wordsAfter($position), $typing, $guess) === FALSE, ARRAY_FILTER_USE_KEY);

		if($reading['object']->empty() and $linksKept !== []) {

			$cElementNameable = $intention::getNameable($cElement);
			$wordsLinked = $words + $links;
			ksort($wordsLinked);

			// Le nom entier peut porter lui-même une liaison : « pomme de terre de 3 kg » continue Pomme de terre.
			$linksKept = array_filter($linksKept, function(string $link, int $position) use($cElementNameable, $wordsLinked) {

				$wordsBefore = array_values(array_filter($wordsLinked, fn(int $positionWord) => $positionWord < $position, ARRAY_FILTER_USE_KEY));
				$wordsNamed = array_values(self::withoutLinks($wordsBefore));

				return (
					$wordsNamed !== [] and
					$cElementNameable->find(fn(\Element $eElement) => array_values(self::withoutLinks(self::split($eElement['name']))) === $wordsNamed)->notEmpty() and
					self::findObjects($cElementNameable, implode(' ', [...$wordsBefore, $link]))->notEmpty()
				);

			}, ARRAY_FILTER_USE_BOTH);

		}

		$words += $linksKept;
		ksort($words);

		return self::getPending($words);

	}

}
?>
