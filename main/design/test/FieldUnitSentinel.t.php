<?php
namespace design;

/**
 * Test-sentinelle : aucune unité neuve posée en addon à côté de son champ.
 *
 * Décidé le 2026-12-03, au lot unites-bascule : une unité accolée à son champ (€, %, mois, ha)
 * s'écrit `$d->unit` dans un describer, ou `$form->unit()` juste après le champ, et se lit dans le
 * cadre du champ. L'addon gris reste aux gestes, aux icônes et aux mots qui ne sont pas des unités.
 *
 * Elle relève, dans les fichiers de présentation, un append ou un addon dont la valeur est une chaîne
 * littérale de 40 signes au plus, sans balise ni accolade : `$d->append = s("€")` ou `'%'`,
 * `'append' => s("€")`, et `->addon(s("€"))` posé à la main ou rendu par la closure d'un append.
 * Elle relève aussi le texte qui ouvre une valeur composée, quand une balise ou une concaténation le
 * suit : `->addon('€ <small>TTC</small>')` ou `->addon('€ '.$taxes)` rendent « € ».
 * Une chaîne courte n'est pas toujours une unité. Les mots d'un intervalle (« Du », « au »), un
 * préfixe (« Montant »), une phrase qui situe un délai (« jours avant la distribution ») restent en
 * addon : chacun se déclare dans WORDS, par son fichier et son texte, avec ce qui en fait autre chose
 * qu'une unité. C'est la seule voie pour un fichier neuf. Le mot déclaré couvre toutes ses poses dans
 * son fichier.
 *
 * Le reste est déclaré par fichier, en nombre, et ne peut que baisser : les poses des lots à venir,
 * pas encore triées, où des mots qui ne sont pas des unités attendent encore leur passage dans WORDS
 * (« de », « à », « Dose »), et les unités qu'un JS ou une feuille de style vise tant que son script
 * ne suit pas (`unit()` ne prend pas d'attribut) : contract.js, composition.js, maintenance.js et
 * projection.js en visent. Relevé sur origin/main augmenté des lots 1 (accounting) et 2 (base), le 2026-12-03.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une unité passée par une variable (`$form->addon($unit)`) ou par une chaîne à paramètres
 *   (`s("{value} €", …)`) ;
 * - une unité écrite en dur dans le HTML (`<span class="input-group-addon">€</span>`), ou qui ne vient
 *   qu'après une balise (`->addon('<small>€</small>')`) ;
 * - un append en tableau (`$d->append = [s("jours"), …]`), où la chaîne n'est pas la valeur entière.
 *
 * Lancement : dev/test package=design file=FieldUnitSentinel
 */
class FieldUnitSentinelTest extends \dev\SentinelTest {

	const RULE = 'fieldUnit';

	const RULE_WORD = 'fieldUnitWord';

	/**
	 * Les mots qui ne sont pas des unités, `chemin:mot` => ce qui en fait autre chose qu'une unité.
	 */
	const WORDS = [
		'accounting/bank/ui/Cashflow.u.php:Montant' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'accounting/bank/ui/Statement.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'accounting/bank/ui/Statement.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'accounting/financialYear/ui/ClosingDeferral.u.php:du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'accounting/financialYear/ui/ClosingDeferral.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'accounting/preaccounting/ui/Preaccounting.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'accounting/preaccounting/ui/Preaccounting.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'base/hr/ui/Absence.u.php:à' => 'borne d\'un intervalle, le mot qui relie deux champs et non l\'unité de l\'un',
		'base/product/ui/Product.u.php:jours avant la livraison' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'base/structure/ui/Invite.u.php:Code d\'invitation' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'base/structure/ui/Structure.u.php:Année' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'commercialisation/amap/ui/Balance.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Balance.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Review.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Review.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Configuration.u.php:+ NOM Prénom' => 'complément d\'un format de nom, qui dit ce que le champ précède',
		'commercialisation/amap/ui/Configuration.u.php:jours avant l\'échéance' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/amap/ui/Configuration.u.php:jours avant la distribution' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/amap/ui/Configuration.u.php:par adhérent et par an' => 'rythme qui suit le montant, et non son unité',
		'commercialisation/amap/ui/Configuration.u.php:Personnes attendues' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'commercialisation/amap/ui/Contract.u.php:+ NOM Prénom' => 'complément d\'un format de nom, qui dit ce que le champ précède',
		'commercialisation/amap/ui/Contract.u.php:jours après la clôture' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/amap/ui/Contract.u.php:jours avant la distribution' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/amap/ui/Contract.u.php:À partir du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Contract.u.php:jusqu\'au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/ContractProduct.u.php:par distribution' => 'rythme qui suit la quantité, et non son unité',
		'commercialisation/amap/ui/Distribution.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Distribution.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Distribution.u.php:À partir du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Distribution.u.php:jusqu\'au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Distribution.u.php:de' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Distribution.u.php:à' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Membership.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Membership.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/amap/ui/Producer.u.php:jours avant la distribution' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/local/ui/Place.u.php:de' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/local/ui/Place.u.php:à' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/pass/ui/Offer.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/pass/ui/Offer.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/payment/ui/Wallet.u.php:+' => 'signe placé avant le champ, qui dit le sens du montant et non son unité',
		'commercialisation/quotation/ui/Community.u.php:au-dessus de' => 'préfixe qui situe la valeur par rapport au seuil, placé avant le champ, et non son unité',
		'commercialisation/quotation/ui/Community.u.php:en dessous de' => 'préfixe qui situe la valeur par rapport au seuil, placé avant le champ, et non son unité',
		'commercialisation/selling/ui/Configuration.u.php:jours après la première relance' => 'phrase qui situe un délai au-delà de son unité, rangée hors de l\'unité par la fiche fieldUnit',
		'commercialisation/selling/ui/Invoice.u.php:Ventes de moins de' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'commercialisation/shop/ui/Date.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/shop/ui/Date.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/shop/ui/Date.u.php:Ouverture' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'commercialisation/shop/ui/Date.u.php:Fermeture' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'commercialisation/shop/ui/Open.u.php:à' => 'mot qui relie le jour à l\'heure, entre deux champs, et non l\'unité de l\'un',
		'commercialisation/shop/ui/Point.u.php:de' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/shop/ui/Point.u.php:à' => 'borne d\'un intervalle d\'heures, le mot qui relie deux champs et non l\'unité de l\'un',
		'commercialisation/shop/ui/Shop.u.php:Mode de règlement' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'community/forum/ui/Space.u.php:/communaute/salon/' => 'chemin de l\'adresse, que la saisie complète, et non son unité',
		'main/design/ui/Design.u.php:par kg' => 'rythme posé après l\'unité, la démonstration voulue de la fiche fieldUnit',
		'main/design/ui/Design.u.php:à' => 'borne d\'un intervalle, le mot qui relie deux champs et non l\'unité de l\'un',
		'production/map/ui/Bed.u.php:Préfixe' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/map/ui/Bed.u.php:Début de numérotation' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/map/ui/Bed.u.php:Suffixe' => 'suffixe du nom d\'une planche, qui nomme la valeur du champ et non son unité',
		'production/map/ui/Onboarding.u.php:Nombre de planches' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/map/ui/Season.u.php:Depuis' => 'borne d\'un intervalle de saisons, le mot qui relie deux champs et non l\'unité de l\'un',
		'production/map/ui/Season.u.php:jusqu\'à' => 'borne d\'un intervalle de saisons, le mot qui relie deux champs et non l\'unité de l\'un',
		'production/plant/ui/VarietyRating.u.php:Espèce' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/series/ui/GardenChairs.u.php:Séries vers' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/series/ui/Task.u.php:Dose' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/series/ui/Task.u.php:Bouillie' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/series/ui/Task.u.php:Intrant' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/series/ui/Task.u.php:Surface traitée' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/work/ui/Routine.u.php:longueur' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'production/work/ui/Routine.u.php:largeur' => 'préfixe qui nomme la valeur, placé avant le champ, et non son unité',
		'main/learning/ui/DateSequence.u.php:à' => 'borne d\'un intervalle, le mot qui relie deux champs et non l\'unité de l\'un',
		'main/learning/ui/EnrollmentQuestion.u.php:1' => 'rang de l\'échelle dont le champ écrit le libellé, placé avant lui, pas l\'unité de la valeur',
		'main/learning/ui/EnrollmentQuestion.u.php:5' => 'rang de l\'échelle dont le champ écrit le libellé, placé avant lui, pas l\'unité de la valeur',
		'main/learning/ui/Share.u.php:Du' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
		'main/learning/ui/Share.u.php:au' => 'borne d\'un intervalle de dates, le mot qui relie deux champs et non l\'unité de l\'un',
	];

	const DECLARED = [
		'internal/data/ui/PdpHistory.u.php' => 1,
		// « graine(s) », que le choix entre graines et grammes remplace quand la variété porte un poids de mille graines : reste en addon
		'production/plant/ui/Variety.u.php' => 1,
		'production/series/ui/Series.u.php' => 1,
		// « € » d'une règle de composition, que composition.js récrit avec l'unité choisie : reste en addon
		'production/toolbox/ui/CompositionSpecies.u.php' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE) {
				continue;
			}

			$lines = [];

			foreach(self::findUnit(explode("\n", file_get_contents($path))) as [$line, $word]) {

				if(array_key_exists($file.':'.$word, self::WORDS)) {
					$this->addFoundKey(self::RULE_WORD, $file, $word, $line);
				} else {
					$lines[] = $line;
				}

			}

			$this->addFound(self::RULE, $file, $lines);

		}

	}

	/**
	 * Chaque append ou addon d'une chaîne littérale courte, par sa ligne et par le texte de la chaîne.
	 *
	 * @param string[] $lines
	 * @return array{int, string}[]
	 */
	public static function findUnit(array $lines): array {

		$literal = '(?:s\("([^"<{}$]{1,40})"\)|s\(\'([^\'<{}]{1,40})\'\)|\'([^\'<{}]{1,40})\'|"([^"<{}$]{1,40})")';

		// Le texte qui ouvre une valeur composée : la chaîne se coupe sur une balise, ou se referme sur une concaténation
		$head = '(?:s\("([^"<{}$]{1,40})(?:<|"\)\s*\.)|s\(\'([^\'<{}]{1,40})(?:<|\'\)\s*\.)|\'([^\'<{}]{1,40})(?:<|\'\s*\.)|"([^"<{}$]{1,40})(?:<|"\s*\.))';

		$found = [];

		foreach($lines as $position => $line) {

			preg_match_all('/(?:\$d->append\s*=\s*|\'append\'\s*=>\s*|->addon\(\s*)(?:'.$literal.'(?=\s*[;,)\]])|'.$head.')/', $line, $matches, PREG_SET_ORDER);

			foreach($matches as $match) {
				$found[] = [$position + 1, implode('', array_slice($match, 1))];
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$this->assertEquals([[1, '€'], [2, '%'], [3, '%'], [4, '€'], [5, '€ '], [6, 'mois'], [7, 'Montant'], [8, 'Du'], [8, 'au']], self::findUnit([
			'$d->append = s("€");',
			'$d->append = \'%\';',
			'$d->append = fn(\util\FormUi $form) => $form->addon(s("%"));',
			'	return $form->addon(s("€"));',
			'.$form->addon(\'€ \')',
			'[\'append\' => s("mois")]',
			'$h .= $form->addon(s(\'Montant\'));',
			'$h .= $form->addon(s("Du")).$form->date(\'from\').$form->addon(s("au"));',
		]));

		$this->assertEquals([[1, '€ '], [2, '€ '], [3, '€'], [4, '€ ']], self::findUnit([
			'$form->addon(\'€ <small>\'.$taxes.\'</small>\')',
			'$form->addon(\'€ \'.($vat ? \'<small>HT</small> \' : \'\'))',
			'$d->append = s("€").\' HT\';',
			'\'append\' => "€ <small>TTC</small>"',
		]));

		$this->assertEquals([], self::findUnit([
			'$d->unit = s("€");',
			'.$form->unit(s("%"))',
			'$d->append = fn(\util\FormUi $form) => $form->addon(\Asset::icon(\'search\'));',
			'$h .= $form->addon($unit);',
			'$d->append = s("{value} €", [\'value\' => $value]);',
			'$h .= $form->addon(\'<span class="proof-vat-currency">€</span>\');',
			'$h .= $form->addon(\'<small>\'.s("(séparés par des virgules)").\'</small>\');',
			'$d->append = \'<span class="crop-field-young-plant">\'.s("graine(s) / plant").\'</span>\';',
			'$d->append = OperationUi::getButtons($index);',
		]));

	}

	public function testFieldUnit(): void {

		$this->assertRatchet(self::RULE, self::DECLARED, 'unité posée en addon à côté de son champ (le code fait foi : $d->unit dans un describer, $form->unit() juste après le champ ; un mot qui n\'est pas une unité reste en addon et se déclare dans WORDS, par son fichier et son texte, avec ce qui en fait autre chose qu\'une unité ; DECLARED ne prend pas de fichier neuf, et un fichier déclaré ne monte pas)');

	}

	public function testFieldUnitWord(): void {

		$this->assertDeclared(self::RULE_WORD, self::WORDS, 'mot déclaré comme n\'étant pas une unité');

	}

}
?>
