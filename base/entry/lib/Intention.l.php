<?php
namespace entry;

/**
 * Le contrat d'une intention : ce que le verbe de la phrase fait faire.
 *
 * Une intention publique s'inscrit dans `EntrySetting::INTENTIONS`, celle d'un package fermé par son
 * observateur (`EntryLib::getIntentions()`). Le moteur (`EntryLib`) lui confie, dans
 * cet ordre : les mots qui désignent son objet (`readObject()`), puis, une fois les compléments lus,
 * la résolution de ce qui reste à décider (`resolve()`), enfin la préparation et l'écriture
 * (`prepare()`, `write()`). Les compléments déclarent à quelles intentions publiques ils s'accrochent
 * (`ComplementLib::getIntentions()`) ; une intention déclarée, qu'un complément de `base/entry` ne peut
 * pas nommer, dit elle-même ceux qu'elle lit (`getComplements()`).
 *
 * Aucune méthode ne rend de texte : la réponse est faite de données, et c'est l'écran de l'intention
 * qui les dit, une classe `IntentionUi` (`HarvestIntentionUi` pour `HarvestIntentionLib`).
 */
abstract class IntentionLib {

	// Ce que fait la ligne d'import (`getAttach()`) : elle dépose le fichier, ou mène à l'aperçu de l'offre qui ouvre
	// l'import, là où la structure ne l'a pas.
	const string ATTACH_DEPOSIT = 'deposit';
	const string ATTACH_PREVIEW = 'preview';

	/**
	 * Le droit d'écrire ce que l'intention écrit. Le champ ne lit que les intentions que le membre peut
	 * écrire et que la structure tient (`EntryLib::getAllowed()`), et sa page refuse celui qui n'en a aucune.
	 */
	abstract public static function canWrite(\structure\Structure $eStructure): bool;

	/**
	 * La structure tient-elle ce que l'intention écrit : un réglage qui le coupe retire l'intention du champ,
	 * de l'éventail comme des mots qu'il lit, au lieu de la refuser une fois la phrase dite.
	 */
	public static function acceptWrite(\structure\Structure $eStructure): bool {
		return TRUE;
	}

	/**
	 * Un document reçu d'ailleurs fait-il ce que l'intention écrit : la liste propose alors en tête de l'importer
	 * (`ATTACH_DEPOSIT`), ou l'aperçu de l'offre qui l'ouvre (`ATTACH_PREVIEW`), ligne que `IntentionUi::getAttach()`
	 * dessine. `NULL` sans import. Lue sur l'intention de la phrase, qu'une lecture ne retient que si le membre peut
	 * l'écrire.
	 */
	public static function getAttach(\structure\Structure $eStructure): ?string {
		return NULL;
	}

	/**
	 * L'intention écrit-elle le planning : la lecture montre alors les actions principales de la structure, dont
	 * la pastille de semaine d'une série prend les couleurs (`entry.p.php`, `read`).
	 */
	public static function writesPlanning(): bool {
		return FALSE;
	}

	/**
	 * L'écriture pose-t-elle le temps de la personne choisie en puce « Par » (`TimeIntentionLib::resolveUser()`),
	 * plutôt que celui de qui saisit.
	 */
	public static function readsUser(): bool {
		return FALSE;
	}

	/**
	 * Le jour dit reste-t-il en jeton pour la saisie suivante (`entry.p.php`, `doWrite`) : une série de saisies
	 * d'un même jour passé ne le redit pas à chaque ligne.
	 */
	public static function keepsDate(): bool {
		return TRUE;
	}

	/**
	 * Le jour qui reste en jeton quand l'intention le garde (`keepsDate()`), `NULL` pour aujourd'hui, qui n'a pas de
	 * jeton : le jour dit, tapé ou posé par une puce du jour, sauf un jour à venir, qu'une intervention à faire peut
	 * porter : son jeton se relirait au plus récent jour passé de ce nom (`DateComplementUi::getToken()`).
	 */
	public static function getKeptDate(array $reading): ?string {

		$date = $reading['complements']['date'];

		return (DateComplementLib::isDate($date) and $date < \Clock::date()) ? $date : NULL;

	}

	/**
	 * Ce que la liste propose de nouveau quand l'objet de l'écriture précédente (`$object`, son id) revient en
	 * tête d'une phrase qui ne le nomme pas encore, parmi les objets de l'intention (`$cElement`). Vide pour une
	 * intention qui ne se saisit pas ainsi en série.
	 */
	public static function getAgain(\Collection $cElement, int $object): \Collection {
		return new \Collection();
	}

	/**
	 * Les pièces de l'accueil que l'écriture et l'annulation peuvent changer, par leur nom de
	 * `dashboard\DashboardLib::getBlocks()` ou, pour une ligne de la file de ce qui attend un geste, de
	 * `dashboard\DashboardLib::getContributions()`. Faites depuis le « + » sur l'accueil, leur réponse redessine
	 * celles que l'écran montre (`HomeLib::getChange()`). L'intention les nomme parce qu'elle seule sait ce qu'elle
	 * écrit, et le moteur de l'accueil n'a pas à connaître le champ.
	 */
	public static function getDashboardBlocks(): array {
		return [];
	}

	/**
	 * Les clés de `EntrySetting::COMPLEMENTS` que l'intention lit en plus de ceux qui s'accrochent à elle
	 * (`EntryLib::getComplements()`).
	 */
	public static function getComplements(): array {
		return [];
	}

	/**
	 * L'intention lit-elle elle-même les mots que les compléments laissent (les articles d'une vente) : un
	 * début de mot en cours de frappe peut alors être l'un des siens, et un complément ne le devine pas
	 * (`DateComplementLib`). Le « s » de « salade » n'est pas samedi.
	 */
	public static function readsRest(): bool {
		return FALSE;
	}

	/**
	 * Le jour déjà dit, par une puce ou tapé, tient-il pendant qu'un autre se tape (`DateComplementLib`) : la
	 * lecture reste sur lui jusqu'à ce que l'autre le remplace.
	 */
	public static function retainsDate(): bool {
		return FALSE;
	}

	/**
	 * Les mots qui désignent l'intention, sans accent et en minuscules, tels que `EntryLib::split()`
	 * les rend.
	 */
	abstract public static function getWords(): array;

	/**
	 * Le verbe est-il obligatoire : la phrase sans verbe ne se lit pas avec lui (`EntryLib::readImplicit()`).
	 * C'est le choix d'une intention dont l'objet peut porter le nom d'un objet d'une autre (un client et
	 * une espèce) : deviner le verbe écrirait la mauvaise.
	 */
	public static function isExplicit(): bool {
		return FALSE;
	}

	/**
	 * Le champ vide cherche-t-il dans les objets de l'intention (`EntryLib::search()`) : ceux d'une intention qui ne
	 * se devine pas s'y proposent quand même, le choix de l'un posant le verbe. Celles qui se devinent par défaut.
	 */
	public static function isSearched(): bool {
		return (static::isExplicit() === FALSE);
	}

	/**
	 * Ce que le champ vide cherche de l'intention en plus de ses objets (`EntryLib::search()`), chacun nommé par
	 * `name` : rien par défaut.
	 */
	public static function getSearchedLines(\structure\Structure $eStructure): \Collection {
		return new \Collection();
	}

	/**
	 * Un objet de l'intention se lit-il sans verbe (`EntryLib::readImplicit()`) : ni nommé, ni proposé dans la
	 * liste. `isExplicit()` en décide pour tous les objets d'une intention, celle-ci pour chacun, avec ce que la
	 * phrase a déjà dit (`$reading`) : le temps et la coche ne devinent leur verbe que sur une action de Culture,
	 * le nom d'une autre pouvant être celui d'un client, d'un produit ou d'une espèce, ou sur une autre devant une
	 * durée (HN-B14, 25/10 ; HN-B25, 26/10 ; `TimeIntentionLib::isImplicit()`).
	 */
	public static function isImplicit(\Element $eElement, array $reading): bool {
		return TRUE;
	}

	/**
	 * Les compléments lus rendent-ils lisibles sans verbe des objets que `isImplicit()` écartait avant eux : la
	 * lecture qui n'a pas encore nommé son objet les relit alors (`EntryLib::readText()`).
	 */
	public static function widensObjects(array $reading): bool {
		return FALSE;
	}

	/**
	 * Ce qui départage, sans verbe, deux intentions qui lisent la même phrase aussi bien et nomment le même
	 * objet par les mêmes mots (`EntryLib::readImplicit()`) : la plus haute l'emporte, 0 par défaut. La coche
	 * lit la phrase du temps et ne s'en distingue que par ce qu'elle trouve à cocher.
	 */
	public static function getImplicitPrecedence(array $reading): int {
		return 0;
	}

	/**
	 * Écartée par la précédence, la lecture a-t-elle encore quelque chose à écrire que l'écran de la gagnante
	 * peut proposer (`EntryLib::readImplicit()`) : seule la coche le dit, sous le temps (lot S4c).
	 */
	public static function isOffered(array $reading): bool {
		return FALSE;
	}

	/**
	 * Le refus qui dit ce qui manque quand la phrase nomme un objet de l'intention que sa lecture écarte (une espèce
	 * sans série à récolter, une action hors de Culture sans durée), en données (`['reason' => …]`), `NULL` sinon,
	 * par défaut. Il prend la place de `object` (`EntryLib::readText()`), et c'est lui qui se lit quand aucune
	 * intention ne comprend une phrase sans verbe (`EntryLib::readImplicit()`).
	 *
	 * `$cElement` est la collection où l'objet a été cherché (`getObjects()`). `$ending` dit que les mots en attente
	 * finissent la phrase, liaisons mises à part : ils peuvent alors encore commencer un nom plus long. `$implicit`
	 * dit la lecture d'une phrase sans verbe, où le verbe de l'intention a été posé devant elle.
	 */
	public static function getMissing(\structure\Structure $eStructure, array $reading, \Collection $cElement, bool $ending, bool $implicit): ?array {
		return NULL;
	}

	/**
	 * Tous les objets que l'intention connaît par leur nom, qu'elle les lise ou non dans cette phrase : un mot
	 * qu'aucun ne porte est un mot que le champ ne connaît pas (`EntryLib::readUnknown()`). Ceux de
	 * `getObjects()` par défaut.
	 */
	public static function getKnown(\structure\Structure $eStructure, array $reading): \Collection {
		return static::getObjects($eStructure, $reading);
	}

	/**
	 * Les objets dont la phrase peut dire le nom entier avant qu'une liaison ne le continue
	 * (`EntryLib::getPendingRead()`), parmi ceux que `getObjects()` a rendus et qu'ils portent. Ceux-ci par
	 * défaut.
	 */
	public static function getNameable(\Collection $cElement): \Collection {
		return $cElement;
	}

	/**
	 * Les objets que l'intention sait nommer pour cette structure, dans l'ordre où l'écran les
	 * propose. C'est la liste où `readObject()` cherche, et celle que l'écran filtre par le mot en
	 * attente.
	 *
	 * `$reading` porte le jour dit et les compléments lus, vides au premier appel, qui précède leur
	 * lecture. `$cElementRead` est ce que le même appel a rendu pour la même phrase avant qu'un complément
	 * ne dise un autre jour ou ne restreigne les objets. L'intention y reprend ce qui ne dépend ni de l'un
	 * ni de l'autre, plutôt que de le relire.
	 */
	abstract public static function getObjects(\structure\Structure $eStructure, array $reading, \Collection $cElementRead = new \Collection()): \Collection;

	/**
	 * Les objets que la liste montre, parmi ceux que la frappe a trouvés (`EntryLib::findObjects()`) : une
	 * intention aux objets nombreux y borne la liste et la range, et seule la liste en paie le coût, jamais la
	 * lecture de la phrase.
	 */
	public static function getShown(\structure\Structure $eStructure, array $reading, \Collection $cElement): \Collection {
		return $cElement;
	}

	/**
	 * Les noms proches que la liste montre, parmi ceux que `EntryLib::findClose()` a trouvés : ceux d'une frappe juste
	 * par défaut.
	 */
	public static function getShownClose(\structure\Structure $eStructure, array $reading, \Collection $cElementClose): \Collection {
		return static::getShown($eStructure, $reading, $cElementClose);
	}

	/**
	 * Les `$limit` premiers d'une liste montrée, qui retient si elle en a laissé d'autres (`partial`) : la liste
	 * coupée ne peut plus dire combien il y en avait, et l'écran ne doit pas compter sur elle
	 * (`IntentionUi::getPartial()`).
	 */
	protected static function sliceShown(\Collection $cElement, int $limit): \Collection {

		$cElementShown = $cElement->slice(0, min($limit, $cElement->count()), preserveKeys: TRUE);
		$cElementShown->setProperty('partial', $cElement->count() > $limit);

		return $cElementShown;

	}

	/**
	 * Les objets que l'écran propose et que la frappe trouve par le début de leur nom : tous, sauf ceux
	 * qu'une intention ne garde que pour lire une phrase entière.
	 */
	public static function getListed(\Collection $cElement): \Collection {
		return $cElement;
	}

	/**
	 * Les objets que l'écran ne propose qu'une fois le début de leur nom tapé (`getShown()`), et que la frappe
	 * complète alors comme les autres (`EntryLib::getCompletion()`) : aucun par défaut.
	 */
	public static function getTyped(\Collection $cElement): \Collection {
		return new \Collection();
	}

	/**
	 * Réclame dans `$words` les mots qui nomment l'objet, et rend l'objet trouvé (un élément vide
	 * sinon). Passe avant les compléments : un nom d'objet peut contenir un mot qu'un complément
	 * réclamerait (« Radis botte », « Pomme de terre »).
	 */
	abstract public static function readObject(\Collection $cElement, array &$words): \Element;

	/**
	 * Les premiers mots qui nomment plusieurs objets sans en désigner un, quand la phrase continue après eux
	 * et que `readObject()` n'y a rien lu : la liste propose ces objets plutôt que de refuser la phrase, et
	 * l'objet choisi garde la suite (`EntryLib::readText()`). `NULL` par défaut, l'objet se nommant entier.
	 */
	public static function readAmbiguous(\Collection $cElement, array $words): ?array {
		return NULL;
	}

	/**
	 * Réclame dans `$words` les mots qui précisent l'objet posé (la variété et le calibre d'une récolte), et en
	 * pose la lecture dans `$reading`. Passe après l'objet, nommé ou posé par la case, et avant les compléments :
	 * un tel nom peut porter un nombre que la quantité prendrait (« De Détroit 2 »). Rien par défaut.
	 *
	 * `$cElement` est la collection où l'objet a été lu (`getObjects()`).
	 */
	public static function readQualifiers(\structure\Structure $eStructure, array &$reading, array &$words, \Collection $cElement): void {
	}

	/**
	 * La clé de l'objet dont le nom est la plus longue suite de mots de la phrase, chaque mot au singulier
	 * ou au pluriel (« pommes de terre », « courgettes », « choux »), `NULL` si aucun ne l'est. Ses mots sont
	 * retirés de `$words`.
	 *
	 * `$withoutLinks` compare les noms sans leurs liaisons, pour des mots que le moteur a déjà lus sans
	 * elles (`EntryLib::withoutLinks()`) : « pommes terre » nomme alors Pomme de terre.
	 *
	 * `$anchored` ne cherche le nom qu'au premier des mots, pour une phrase qui en nomme plusieurs à la suite
	 * (les articles d'une vente) : chacun se lit là où le précédent s'arrête. Une telle phrase relit les mêmes
	 * noms à chaque article : `$split` les reçoit découpés une fois pour toutes (`splitNames()`), le découpage
	 * étant ce qui coûte.
	 */
	protected static function readName(\Collection $cElement, array &$words, bool $withoutLinks = FALSE, bool $anchored = FALSE, array $split = []): mixed {

		if($split === []) {
			$split = self::splitNames($cElement, $withoutLinks);
		}

		$positions = array_keys($words);

		$keyFound = NULL;
		$found = [];

		foreach($cElement as $key => $eElement) {

			$names = $split[$key];

			if(count($names) <= count($found)) {
				continue;
			}

			$starts = $anchored ? 1 : count($positions);

			for($start = 0; $start < $starts and $start + count($names) <= count($positions); $start++) {

				$matched = [];

				foreach($names as $offset => $name) {

					$position = $positions[$start + $offset];

					if(in_array($words[$position], [$name, $name.'s', $name.'x'], TRUE) === FALSE) {
						$matched = [];
						break;
					}

					$matched[] = $position;

				}

				if($matched !== []) {
					$keyFound = $key;
					$found = $matched;
					break;
				}

			}

		}

		foreach($found as $position) {
			unset($words[$position]);
		}

		return $keyFound;

	}

	/**
	 * Les mots qui suivent un nom entier le continuent-ils dans le nom d'un autre objet ? Ce nom n'est alors pas
	 * celui qu'on dit : « pomme de t » et « pomme d'a » commencent Pomme de terre et Pomme d'api, pas Pomme. Les
	 * liaisons se lisent jusqu'au premier mot qui n'en est pas une, que le nom plus long peut ne commencer que
	 * par ses premières lettres : « pomme de terre mo 3 » commence Pomme de terre mona. Un nombre ne continue pas
	 * un nom, il en dit la quantité, mais une liaison tapée devant lui dit déjà le nom plus long : « pomme de 3 »
	 * n'est pas trois pommes. Une liaison tapée devant une date est celle de la date : « h du 10/07 3 kg » récolte
	 * H le 10 juillet, même quand H du Japon existe.
	 *
	 * `$wordsAfter` sont les mots tapés derrière le nom, liaisons comprises (`getWordsAfter()`).
	 */
	protected static function isContinued(\Collection $cElement, \Element $eElement, array $wordsAfter): bool {
		return self::getContinuing($cElement, $eElement, $wordsAfter)->notEmpty();
	}

	/**
	 * Les objets dont les mots qui suivent un nom entier continuent le nom (`isContinued()`), aucun quand ils ne
	 * le continuent pas.
	 */
	protected static function getContinuing(\Collection $cElement, \Element $eElement, array $wordsAfter): \Collection {

		$wordsContinuing = [];

		foreach(array_keys($wordsAfter) as $index => $position) {

			$word = $wordsAfter[$position];

			if(preg_match('/\p{L}/u', $word) === 0) {

				// Le dernier mot peut se taper encore, et l'intention qui devine un mois sur son début le lira en
				// date : « h du 14 juil » commence déjà le 14 juillet.
				if(DateComplementLib::startsAt(array_slice($wordsAfter, $index, preserve_keys: TRUE), array_key_last($wordsAfter), static::readsRest() === FALSE)) {
					return new \Collection();
				}

				break;

			}

			$wordsContinuing[] = $word;

			if(in_array($word, EntrySetting::LINKS, TRUE) === FALSE) {
				break;
			}

		}

		if($wordsContinuing === []) {
			return new \Collection();
		}

		return EntryLib::findObjects($cElement, $eElement['name'].' '.implode(' ', $wordsContinuing));

	}

	/**
	 * Les mots tapés derrière ceux d'un nom (`$named`), par position.
	 */
	protected static function getWordsAfter(array $words, array $named): array {

		$positionLast = max(array_keys($named));

		return array_filter($words, fn(int $position) => $position > $positionLast, ARRAY_FILTER_USE_KEY);

	}

	/**
	 * Le nom de chaque objet découpé comme la phrase (`EntryLib::split()`), par clé, sans ses liaisons avec
	 * `$withoutLinks`.
	 */
	protected static function splitNames(\Collection $cElement, bool $withoutLinks = FALSE): array {

		$split = [];

		foreach($cElement as $key => $eElement) {

			$names = EntryLib::split($eElement['name']);

			$split[$key] = $withoutLinks ? array_values(EntryLib::withoutLinks($names)) : $names;

		}

		return $split;

	}

	/**
	 * Le refus d'un jour dit autre qu'aujourd'hui, en données (`['reason' => …]`), `NULL` s'il est
	 * accepté. Tous le sont par défaut : les bornes appartiennent à ce que l'intention écrit.
	 */
	public static function getDateRefusal(string $date): ?array {
		return NULL;
	}

	/**
	 * Le jour le plus ancien que la saisie admet, `EntrySetting::PAST_DAYS` jours avant aujourd'hui.
	 */
	public static function getPastLimit(): string {
		return date('Y-m-d', \Clock::shift('- '.EntrySetting::PAST_DAYS.' DAYS'));
	}

	/**
	 * Les bornes communes à ce qui s'écrit au passé : rien à l'avance, rien au-delà de
	 * `EntrySetting::PAST_DAYS`.
	 */
	protected static function getPastRefusal(string $date): ?array {

		if($date > \Clock::date()) {
			return ['reason' => 'future'];
		}

		if($date < self::getPastLimit()) {
			return ['reason' => 'past', 'days' => EntrySetting::PAST_DAYS];
		}

		return NULL;

	}

	/**
	 * Décide ce que les mots ne disent pas (la culture, l'unité tenue…), pose l'unique question si
	 * elle manque (`EntryLib::ask()`), le refus si la phrase ne peut pas s'écrire, et la confirmation
	 * quand tout est là.
	 *
	 * `$answers` porte les réponses que l'écran a déjà reçues à une question, par nom de question.
	 */
	abstract public static function resolve(\structure\Structure $eStructure, array &$reading, array $answers): void;

	/**
	 * Les mots en attente cherchent-ils encore ce que l'intention lit elle-même après son objet, le
	 * produit d'une ligne de vente (`lines`) ou l'espèce sous l'action seule d'un temps : le moteur ne les refuse pas comme des mots que personne n'a
	 * réclamés, l'écran les propose comme il propose les objets.
	 */
	public static function isSearching(array $reading): bool {
		return FALSE;
	}

	/**
	 * Construit et valide, hors transaction, tout ce que l'écriture posera. ⚠️ Un `Fail` journalisé
	 * dans une transaction ne la défait pas : c'est pourquoi rien de ce qui peut échouer à la
	 * validation ne doit rester pour `write()`.
	 */
	abstract public static function prepare(\structure\Structure $eStructure, array &$reading): void;

	/**
	 * Écrit, dans la transaction ouverte par `EntryLib::write()`, sur le modèle que rend `getModel()`.
	 * Un refus s'y lève par `$fw->validate()`, que `EntryLib::write()` rattrape pour défaire la
	 * transaction avant de le relancer.
	 */
	abstract public static function write(\structure\Structure $eStructure, array &$reading): void;

	/**
	 * Ce qui suit l'écriture une fois sa transaction validée, hors base. Rien par défaut.
	 */
	public static function afterCommit(\structure\Structure $eStructure, array &$reading): void {
	}

	/**
	 * Ce que l'annulation défera, lu et contrôlé hors transaction à partir du jeton que la pastille poste
	 * (`undo`, posé par `afterCommit()`), `NULL` si le jeton ne désigne plus rien que le membre connecté
	 * puisse annuler. Un refus s'y journalise, `EntryLib::prepareCancel()` le lève. La clé `date` dit le
	 * jour de la saisie annulée.
	 */
	abstract public static function getCancellation(\structure\Structure $eStructure, string $ticket): ?array;

	/**
	 * Annule, dans la transaction ouverte par `EntryLib::cancel()` sur le modèle de `getModel()`. Rend
	 * `FALSE` quand une autre annulation l'a devancée : rien ne s'est alors écrit.
	 */
	abstract public static function cancel(array $cancellation): bool;

	/**
	 * Ce qui suit l'annulation une fois sa transaction validée, hors base. Rien par défaut.
	 */
	public static function afterCancel(\structure\Structure $eStructure, array $cancellation): void {
	}

	/**
	 * Le fail d'une annulation qui ne peut plus se faire, dont le message vit dans l'`Alert.u.php` du
	 * package de l'intention.
	 */
	abstract public static function getCancelFail(): string;

	/**
	 * Le modèle qui porte la transaction de l'écriture et de l'annulation : toutes les tables écrites doivent vivre sur
	 * son serveur, les transactions s'empilant par serveur (`framework/core/Module.php`).
	 */
	abstract public static function getModel(): \ModuleModel;

}
?>
