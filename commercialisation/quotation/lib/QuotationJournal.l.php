<?php
namespace quotation;

/**
 * Le journal des décisions prises sur le référentiel des relevés de prix.
 *
 * Même rôle que `plant\VarietyJournalLib` pour les variétés, et pour la même
 * raison : on arbitre sur une copie de travail, et il faut porter les décisions
 * en production sans les ressaisir.
 *
 * L'état, c'est la base : les cotations du référentiel de base (`Quotation` sans
 * communauté). Le journal s'y applique par quotation/configure/journalApply, et
 * ne la double pas : il porte les décisions, une ligne chacune, pour qu'elles se
 * rejouent d'un environnement à l'autre et se relisent dans un diff avant de l'être.
 *
 * Chaque ligne décrit un **état voulu**, jamais un geste :
 *
 *   ['cotation', 'courge', 'Courge spaghetti', 'kg']
 *       cette cotation existe sur cette espèce, comptée dans cette unité
 *
 *   ['rayon', 'basilic', 'Plant de basilic', 'NURSERY']
 *       elle appartient à ce référentiel (VEGETABLE par défaut, donc jamais écrit)
 *
 *   ['saison', 'courge', 'Courge spaghetti', '8,9,10,11']
 *       elle se vend ces mois-là
 *
 *   ['alias', 'courge', 'Courge spaghetti', 'courge spaghetti']
 *       cette graphie de produit revient à cette cotation
 *
 *   ['retrait', 'courge', 'Courge de diversification', 'potiron']
 *       cette graphie ne revient plus à cette cotation
 *
 *   ['refus', 'courge', '', 'courge deco']
 *       cette graphie ne revient à aucune cotation, et ne doit plus être proposée
 *
 * C'est ce qui rend le journal rejouable sans registre : appliquer deux fois la
 * même ligne ne fait rien la seconde fois, et personne n'a à tenir la liste de ce
 * qui a déjà tourné.
 *
 * Le fichier ne se purge qu'une fois ses lignes toutes présentes dans le
 * référentiel, et seulement par quotation/configure/journalPurge. Les refus y
 * restent pour toujours (voir getKept()).
 */
class QuotationJournalLib {

	const FILE = __DIR__.'/quotationJournalData.php';

	const COTATION = 'cotation';
	const RAYON = 'rayon';
	const SAISON = 'saison';
	const ALIAS = 'alias';
	const RETRAIT = 'retrait';
	const REFUS = 'refus';

	/**
	 * Le rayon tel que le journal l'écrit, le nom de la constante, et sa valeur en base.
	 */
	const SECTORS = [
		'VEGETABLE' => Sector::VEGETABLE,
		'FRUIT' => Sector::FRUIT,
		'SMALL_FRUIT' => Sector::SMALL_FRUIT,
		'AROMATIC' => Sector::AROMATIC,
		'NURSERY' => Sector::NURSERY,
		'MUSHROOM' => Sector::MUSHROOM,
	];

	public static function get(): array {

		return file_exists(self::FILE) ? require self::FILE : [];

	}

	/**
	 * La commande complète pour lancer une route, telle qu'on la tape.
	 *
	 * Les scripts se renvoient les uns aux autres : une route seule ne se copie pas
	 * dans un terminal, et c'est en adaptant la forme générique qu'on se trompe
	 * d'environnement.
	 */
	public static function getCommand(string $route, string $arguments = ''): string {

		return 'php framework/lime.php -e '.LIME_ENV.' '.$route.($arguments === '' ? '' : ' '.$arguments);

	}

	/**
	 * Ajoute des lignes, en écartant celles que le journal porte déjà.
	 *
	 * Rend le nombre de lignes réellement ajoutées : c'est ce qui distingue « rien à
	 * faire » de « fait », et une revue qui ne rend rien deux fois de suite dit
	 * qu'on tourne en rond.
	 */
	public static function append(array $entries): int {

		if($entries === []) {
			return 0;
		}

		$journal = self::get();
		$known = [];

		foreach($journal as $entry) {
			$known[implode("\0", $entry)] = TRUE;
		}

		$added = [];

		foreach($entries as $entry) {

			$key = implode("\0", $entry);

			if(isset($known[$key])) {
				continue;
			}

			$known[$key] = TRUE;
			$added[] = $entry;

		}

		if($added === []) {
			return 0;
		}

		self::write(array_merge($journal, $added));

		return count($added);

	}

	/**
	 * Retire les lignes qui portent sur une graphie, et rend leur nombre.
	 *
	 * Le journal ne s'efface pas d'ordinaire. Mais tant qu'il n'a pas été commité,
	 * se raviser doit pouvoir effacer, sinon la revue laisse derrière elle l'ordre
	 * de poser un alias qu'on vient d'écarter.
	 */
	public static function removeAlias(string $graphie): int {

		$journal = self::get();

		$reste = array_values(array_filter(
			$journal,
			fn($entry) => (in_array($entry[0], [self::ALIAS, self::RETRAIT, self::REFUS], TRUE) === FALSE or $entry[3] !== $graphie)
		));

		$retires = count($journal) - count($reste);

		if($retires !== 0) {
			self::write($reste);
		}

		return $retires;

	}

	/**
	 * Les graphies déjà tranchées, quel qu'ait été le verdict.
	 *
	 * Sert à la revue : une graphie acceptée comme une graphie refusée ne doit plus
	 * revenir dans les propositions, sinon le même arbitrage se repose à chaque
	 * passage.
	 */
	public static function getDecided(): array {

		$decided = [];

		foreach(self::get() as $entry) {

			if(in_array($entry[0], [self::ALIAS, self::RETRAIT, self::REFUS], TRUE)) {
				$decided[$entry[3]] = $entry[0];
			}

		}

		return $decided;

	}

	/**
	 * Les mois d'une saison écrite au journal (« 8,9,10,11 »), rangés sans doublon, ou NULL quand la
	 * saison n'en est pas une : un mois hors de 1 à 12, ou aucun mois.
	 *
	 * Le journal s'écrit par quotation/configure/cotation et se corrige à la main. Il se lit donc
	 * comme le champ de la saison, par `Quotation::castSeasonMonths()`, et sans mois comme
	 * `Quotation::properties()`, qui refuse une saison vide : journalApply écrit en base sans
	 * passer par build().
	 */
	public static function getSeasonMonths(string $value): ?array {

		$months = explode(',', $value);

		if(Quotation::castSeasonMonths($months) === FALSE or $months === []) {
			return NULL;
		}

		return $months;

	}

	/**
	 * Le référentiel de base tel que la base le porte, sous la forme que lit getPending() :
	 * le rayon y est écrit comme au journal.
	 */
	public static function getMap(): array {

		$cQuotation = Quotation::model()
			->select(['name', 'sector' => ['sector'], 'seasonMonths', 'aliases'])
			->whereCommunity(NULL)
			->whereStatus(Quotation::ACTIVE)
			->sort('position')
			->getCollection();

		$map = [];

		foreach($cQuotation as $eQuotation) {

			$map[] = [
				'name' => $eQuotation['name'],
				'sector' => array_search($eQuotation['sector']['sector'], self::SECTORS, TRUE),
				'months' => $eQuotation['seasonMonths'],
				'aliases' => $eQuotation['aliases'],
			];

		}

		return $map;

	}

	/**
	 * Les lignes du journal que le référentiel ne porte pas encore.
	 */
	public static function getPending(array $journal, array $map): array {

		$aliases = [];
		$cotations = [];

		foreach($map as $entry) {

			$cotations[$entry['name']] = $entry;

			foreach($entry['aliases'] as $alias) {
				$aliases[$entry['name']][QuotationLib::normalize($alias)] = TRUE;
			}

		}

		$pending = [];

		foreach($journal as $entry) {

			[$type, , $key, $value] = $entry;

			$name = explode('|', $key, 2)[0];

			$present = match($type) {
				self::COTATION => isset($cotations[$key]),
				self::RAYON => (($cotations[$key]['sector'] ?? NULL) === $value),
				self::SAISON => (isset($cotations[$key]) and $cotations[$key]['months'] === self::getSeasonMonths($value)),
				self::ALIAS => isset($aliases[$name][$value]),
				self::RETRAIT => (isset($aliases[$name][$value]) === FALSE),
				// Un refus ne laisse aucune trace dans le référentiel : c'est justement
				// une graphie qu'on a décidé de ne pas y mettre. Le vérifier est
				// impossible, et le journal est le seul endroit qui s'en souvienne.
				self::REFUS => FALSE,
				default => FALSE,
			};

			if($present === FALSE) {
				$pending[] = $entry;
			}

		}

		return $pending;

	}

	/**
	 * Les lignes en attente que journalApply doit encore porter en base : toutes,
	 * sauf les refus, qu'aucune application ne peut porter.
	 */
	public static function getUnapplied(array $journal, array $map): array {

		return array_values(array_filter(
			self::getPending($journal, $map),
			fn(array $entry) => ($entry[0] !== self::REFUS)
		));

	}

	/**
	 * Les lignes que la purge garde, une fois tout appliqué : les refus.
	 *
	 * Le référentiel ne porte pas une graphie refusée, pas plus que celles que
	 * personne n'a encore vues : la revue la reproposerait, et seul le journal s'en
	 * souvient (getDecided()). Un retrait, lui, ne ramène pas la graphie en revue :
	 * l'alias de la même graphie sur une autre cotation la garde reconnue, ou bien
	 * QuotationAliasLib::getProposals() l'écarte, par une règle de getExclusion()
	 * (« sauce tomate » retirée de Tomate à coulis) ou faute de cotation dans son
	 * rayon (« echalote semis », lue comme un plant, l'échalote n'ayant pas de
	 * cotation de pépinière). Le garder ferait même du tort : journalApply fait
	 * gagner le retrait sur l'ajout, et la graphie ne pourrait plus jamais revenir à
	 * sa cotation d'origine.
	 */
	public static function getKept(array $journal): array {

		return array_values(array_filter(
			$journal,
			fn(array $entry) => ($entry[0] === self::REFUS)
		));

	}

	/**
	 * Retire du journal ce que le référentiel porte, et rend le nombre de lignes
	 * retirées. La garde, que tout soit appliqué, est à la charge de l'appelant.
	 */
	public static function purge(): int {

		$journal = self::get();
		$kept = self::getKept($journal);

		self::write($kept);

		return count($journal) - count($kept);

	}

	private static function write(array $journal): void {

		$h = self::getHeader();
		$h .= "return [\n\n";

		// Les colonnes sont alignées sur la ligne la plus large, pas sur une valeur
		// fixe : c'est ce qui rend le fichier lisible en diagonale.
		$widths = [0, 0, 0];

		foreach($journal as $entry) {

			foreach([0, 1, 2] as $column) {
				$widths[$column] = max($widths[$column], mb_strlen(var_export($entry[$column], TRUE)));
			}

		}

		foreach($journal as $entry) {

			$h .= "\t[";

			foreach([0, 1, 2] as $column) {
				$h .= mb_str_pad(var_export($entry[$column], TRUE).',', $widths[$column] + 2);
			}

			$h .= var_export($entry[3], TRUE)."],\n";

		}

		file_put_contents(self::FILE, $h."\n];\n");

	}

	private static function getHeader(): string {

		return "<?php\n".
			"/**\n".
			" * Journal des décisions prises sur le référentiel des relevés de prix.\n".
			" *\n".
			" * Écrit par quotation/configure/review et quotation/configure/cotation.\n".
			" * Appliqué en base par quotation/configure/journalApply.\n".
			" * Purgé par quotation/configure/journalPurge, une fois tout appliqué,\n".
			" * de tout sauf les refus, que la revue lit encore.\n".
			" *\n".
			" * Le format est décrit dans QuotationJournalLib. Chaque ligne est un état\n".
			" * voulu, pas un geste : la rejouer deux fois ne fait rien la seconde.\n".
			" *\n".
			" * Ne pas modifier à la main sans relire ce docblock — l'alignement est refait\n".
			" * à chaque écriture, mais l'ordre des lignes porte l'historique de la revue.\n".
			" */\n";

	}

}
?>
