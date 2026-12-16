<?php
namespace util;

/**
 * Chaque groupe de cases dit s'il sait se vider, et pourquoi.
 *
 * ⚠️ **Le contrat que ce test garde.** Un groupe de cases entièrement décoché ne poste rien : le
 * navigateur n'envoie que les cases cochées. `build()` ne voit donc pas la propriété, la valeur
 * précédente reste en base, et l'écran ne peut pas se vider. `FormUi::checkboxes()` sait poser un
 * champ caché qui répare ça — `['postEmpty' => TRUE]` — mais **il ne peut pas le faire par
 * défaut** : un même nom de champ peut être rendu par plusieurs appels, et il posterait alors une
 * valeur vide par appel, à chaque enregistrement, cases cochées comprises.
 *
 * Le choix se fait donc appel par appel, et ce test existe pour qu'il ne se fasse pas en silence :
 * un appel neuf fait échouer la suite tant qu'il n'a rien déclaré. Sans lui, l'option resterait un
 * piège que le prochain champ de cases reprendrait sans le voir.
 *
 * ⚠️ **L'inventaire se dérive du code par l'analyseur lexical de PHP**, et non par un `grep` : six
 * commentaires du dépôt citent `checkboxes()` pour en parler (`Member.u.php`, `Variant.u.php`,
 * `Offer.u.php`, `Sector.u.php`, `Follow.l.php`), et un relevé textuel les compterait comme des
 * appels.
 *
 * Lancement : dev/test package=util file=CheckboxesEmpty
 */
class CheckboxesEmptyTest extends \Test {

	/**
	 * Ce que chaque fichier déclare, et la raison quand il ne peut pas se vider.
	 *
	 * La clé est le chemin du fichier, le nom du champ seul ne suffirait pas : `qualities[]` est rendu
	 * par trois écrans sans rapport. Le booléen dit si un appel du fichier au moins porte `postEmpty`,
	 * et un fichier à plusieurs appels les compte dans `GROUPES`.
	 */
	const APPELS = [

		// ---- peuvent se vider, et le déclarent par postEmpty ----

		// Les filières qu'une ferme suit : une par ligne de `quotation\Follow` depuis le 13/09/2026,
		// là où c'était le `set` `Configuration.quotationSectors` — le champ a suivi la colonne de
		// `base/structure` vers `quotation`. Ne rien suivre reste une réponse valable, et sans
		// postEmpty tout décocher ne posterait rien : la liste précédente resterait en base.
		// Le même champ est rendu par deux écrans (le panneau de paramétrage et l'encart de
		// saisie), tous deux par ce seul helper, donc un seul appel dans le dépôt.
		'commercialisation/quotation/ui/Sector.u.php' => ['sector[]', TRUE],

		// Les jours travaillés du contrat d'une période : aucun jour coché est une réponse que la mise à
		// jour doit pouvoir enregistrer. L'étape `postEmpty` de `hr\Contract::properties()` écarte la
		// chaîne vide avant le cast.
		'base/hr/ui/Contract.u.php' => ['days[]', TRUE],

		// Les modes qu'un cahier « Carte bancaire » reçoit en plus du sien : n'en recevoir aucun reste une réponse
		// valable, et la propriété refuse un envoi sans le champ caché (`cash\Register::properties()`).
		'accounting/cash/ui/Register.u.php' => ['paymentMethodsReceived[]', TRUE],

		// ---- ne peuvent pas, ou n'en ont pas besoin ----

		// ⚠️ Quatre appels pour un seul nom de champ, un par famille de critères (mesuré à quatre
		// familles : production, resistance, work, quality). postEmpty poserait quatre valeurs
		// vides à chaque enregistrement, cases cochées comprises.
		'crop/plant/ui/Plant.u.php' => ['criteria[]', FALSE],

		// ⚠️ L'écran ne montre que les dates à venir (`DateLib::getFutureByShop()`) : « tout
		// décoché » n'y veut pas dire « aucune date », et le champ ne peut pas parler pour celles
		// qu'il n'affiche pas.
		'commercialisation/shop/ui/Range.u.php' => ['datesList[]', FALSE],

		// Les jours du panneau « Programmer des dates de livraison » : une liste de travail lue par
		// DateLib::prepareCollection(), pas une propriété. Aucun jour coché est refusé
		// (`Date::days.check`), il n'y a donc rien à vider.
		'commercialisation/shop/ui/Date.u.php' => ['days[]', FALSE],

		// Les tuiles de l'étape des livraisons de la mise en route : une liste de travail lue par
		// ShopLib::prepareStartPoints(), pas une propriété. Aucune tuile cochée est refusé
		// (`Date::pointCreate.empty`), il n'y a donc rien à vider.
		'commercialisation/shop/ui/Start.u.php' => ['pointCreate[]', FALSE],

		// Les producteurs du panneau « Ajouter un référent » : une liste de travail lue par la page
		// `referent:doCreateCollection`, pas une propriété. Ne cocher aucune case est refusé
		// (`Referent::producers.check`), il n'y a donc rien à vider.
		'commercialisation/amap/ui/Referent.u.php' => ['producers[]', FALSE],

		// N'en a pas besoin : `qualities` porte un défaut posé après le cast
		// (`Structure.e.php`, `addAfterCast('default')`), donc une propriété absente devient un
		// Set vide et l'écran se vide déjà. Mesuré le 12/09/2026 : absent → 0.
		'base/structure/ui/Structure.u.php' => ['qualities[]', FALSE],
		// N'en a pas besoin : `learning`, l'aide et les articles que le salon propose, porte un défaut
		// posé après le cast (`Space.e.php`, `addAfterCast('default')`), donc une propriété absente
		// devient un Set vide et le salon ne propose plus rien. Seul groupe du formulaire depuis que
		// `attachments` est parti avec le type bug du salon (12/12/2026).
		'community/forum/ui/Space.u.php' => ['learning[]', FALSE],

		// Les critères d'une contribution qu'on propose, une liste par type : rien ne s'enregistre, la contribution
		// créée les tient tous pour remplis, et une liste où manque une case est refusée (`Contribution::criteria.check`).
		'community/project/ui/Contribution.u.php' => ['criteria[<kind>][]', FALSE],

		// Le formulaire public d'adhésion ne fait que créer : aucune valeur précédente ne reste à
		// vider, et une propriété absente laisse la colonne vide.
		'commercialisation/amap/ui/MembershipRequest.u.php' => ['contracts[]', FALSE],

		// Filtres et sélections de travail : rien n'est enregistré sur une propriété, la liste
		// postée est lue telle quelle par la page.
		'main/admin/ui/Statistic.u.php' => ['roles', FALSE],
		'base/structure/ui/Member.u.php' => ['sections[]', FALSE],
		'base/structure/ui/Section.u.php' => [NULL, FALSE],
		'accounting/financialYear/ui/Archive.u.php' => ['documents[]', FALSE],
		'commercialisation/catalog/ui/Offer.u.php' => ['variantsList[]', FALSE],
		'crop/series/ui/Series.u.php' => ['actions[]', FALSE],
		'production/work/ui/Action.u.php' => ['categories[]', FALSE],
		'crop/plant/ui/VarietyRating.u.php' => ['tags[]', FALSE],
		// Les séries d'une espèce que reçoit une récolte du pavé : rien de posté vaut toutes les séries, et le pavé
		// garde une case cochée au moins (`HarvestPlantLib::getReceivingKept()`).
		'production/planning/ui/HarvestEntry.u.php' => ['cultivations[]', FALSE],

		// Les jours de la démonstration des options de formulaire, dans la vitrine du design system
		// (`DesignUi::formOptions()`) : rien ne les enregistre, il n'y a donc rien à vider.
		'main/design/ui/Design.u.php' => ['designDays[]', FALSE],

		// Même propriété, deux écrans sans rapport : aucun ne s'est plaint de ne pas pouvoir se
		// vider, et `qualities` y porte le même défaut après cast que sur la structure.
		'commercialisation/selling/ui/Item.u.php' => ['qualities[]', FALSE],
		'base/product/ui/Product.u.php' => ['qualities[]', FALSE],

		// Les coordonnées et le détail des articles imprimés sur les documents de vente,
		// `documentContacts[]` et `documentItemDetails[]`, deux `set` non nuls : n'en ont pas besoin.
		// Chacun porte un défaut posé après le cast (`selling\Configuration::properties()`,
		// `addAfterCast('default')`), donc une propriété absente devient un ensemble vide et tout
		// décocher vide déjà la colonne. Vérifié par `selling/test/Configuration.t.php`.
		'commercialisation/selling/ui/Configuration.u.php' => ['documentContacts[]', FALSE],

		// Une tentative de quiz, une question à plusieurs réponses : chaque envoi est une tentative
		// neuve, rien n'est gardé en base qu'il faudrait vider, et une question sans case cochée
		// reçoit d'office la réponse vide (`ResponseLib::buildAnswers()`).
		'main/learning/ui/Quiz.u.php' => ['answer[<question>][]', FALSE],

		// Les engagements d'une inscription à une date : rien n'est enregistré par case, la liste
		// postée ne pose que l'heure de l'engagement, et « rien de coché » est refusé
		// (`DateEnrollment::committedAt.commitment`). Il n'y a donc rien à vider.
		'main/learning/ui/DateEnrollment.u.php' => ['commitment[]', FALSE],

		// Les financeurs d'une formation et d'une date, `funding`, un `set` nullable : n'en ont pas
		// besoin. Une propriété absente de l'entrée traverse quand même `build()` et s'y construit à
		// NULL, donc tout décocher vide déjà la colonne ; sur une date, NULL veut dire « reprend ceux
		// de la formation », ce que le décochage doit justement rendre. Le champ caché poserait un
		// ensemble vide, que l'étape `funding.none` ramènerait à NULL : il ne changerait rien.
		// Vérifié par `main/learning/test/Pricing.t.php`, `testFundingEmptied()`, le
		// 2026-10-03 : un financeur coché, puis rien de posté, rend NULL en base.
		// Ce que Ouvretaferme vérifie avant l'inscription, `checks`, `set` non nul, n'en a pas besoin
		// non plus : la propriété absente devient un ensemble vide après le cast
		// (`Course.e.php`, `addAfterCast('default')`), vérifié par `CourseChecksTest::testChecksEmptied()`.
		'main/learning/ui/Course.u.php' => ['funding[]', FALSE],
		'main/learning/ui/Date.u.php' => ['funding[]', FALSE],

		// Une note de l'équipe se rédige et part, elle ne se modifie jamais : aucune valeur en base
		// qu'il faudrait vider. ⚠️ `structureTypes[]` est rendu par trois appels, un par famille
		// de types, et « rien de coché » est refusé (`Note::structureTypes.check`) ; `features[]`
		// vide est une réponse valable, que le défaut posé par la page couvre déjà.
		'internal/communication/ui/Note.u.php' => ['structureTypes[]', FALSE],

		// `paymentMethods`, colonne `json` non nulle. Une propriété absente de l'entrée traverse quand
		// même `build()`, qui parcourt les propriétés demandées et non les clés postées, et le cast
		// `array` rend `[]` d'un NULL sur une colonne non nullable (`Module::cast()`) : tout décocher
		// vide déjà la colonne. Le champ caché y poserait `['']`, que l'étape `available` refuserait.
		'commercialisation/amap/ui/Contract.u.php' => ['paymentMethods[]', FALSE],

		// `membershipMethods`, même colonne `json` non nulle et même mécanisme : tout décocher rend `[]`,
		// et le champ caché poserait `['']`, que l'étape `available` refuserait.
		'commercialisation/amap/ui/Configuration.u.php' => ['membershipMethods[]', FALSE],

		// `training[]` et `funding[]`, deux `set` nullables : une propriété absente de l'entrée traverse
		// `build()`, qui la rend NULL, et NULL veut dire aucune.
		'base/structure/ui/ProducerSurvey.u.php' => ['training[]', FALSE],

		// Les zones d'un export de la mercuriale : lues pour ce seul envoi (`PdfLib`, contrôle de
		// `areas[]`), rien en base à vider.
		'commercialisation/quotation/ui/Pdf.u.php' => ['areas[]', FALSE],

		// Les questions communes posées sur une formation : la page lit `POST('questions', 'array', [])`
		// (`learning/page/course.p.php`), donc tout décocher les écarte toutes.
		'main/learning/ui/EnrollmentQuestion.u.php' => ['questions[]', FALSE],

		// Une réponse d'inscription à une question à plusieurs choix, champ nommé d'après la question :
		// chaque inscription écrit ses réponses neuves, et une réponse facultative laissée vide ne
		// s'écrit pas (`EnrollmentAnswerLib::buildByQuestions()`).
		'main/learning/ui/EnrollmentAnswer.u.php' => [NULL, FALSE],

		// Trois groupes dans ce fichier, aucun ne porte postEmpty.
		// - `productions[]`, colonne `json` non nulle : pour la même raison que `paymentMethods`, tout
		//   décocher rend `[]`, qui veut dire toutes les productions. Le champ caché y poserait `['']`,
		//   que l'étape `productions.unknown` refuserait.
		// - `labels[]` et `labelsBonus[]` sont des `?set` : rien de posté rend NULL, aucun label, sans
		//   champ caché.
		'production/aid/ui/Aid.u.php' => ['productions[]', FALSE],

		// Les tags d'une aide dans l'administration : une liste de travail lue par la page, relue par
		// `TagLib::getByIds()` puis alignée par `AidTagLib::synchronize()`. Rien de posté rend une liste
		// vide, qui retire tous les tags : il n'y a rien à vider.
		// Les exclusions du même panneau (`exclusions[]`) aussi, relues par `AidExclusion::build()` puis
		// alignées par `AidExclusionLib::synchronize()`.
		'production/aid/ui/Admin.u.php' => ['tags[]', FALSE],

		// Les trois listes du périmètre d'une collecte de la mercuriale, un appel chacune
		// (`sectors[]`, `sections[]`, `departments[]`). Aucune n'a de valeur à vider : le périmètre
		// ne s'écrit qu'à l'ouverture, `CollectLib::getPropertiesUpdate()` ne rendant que `name` et
		// `description`. Et sur les filières, aucune case cochée est refusé (`Collect::sectors`,
		// `CollectLib::buildSectors()`).
		'commercialisation/quotation/ui/Collect.u.php' => ['sectors[]', FALSE],

		// Les accès d'une application tierce ne se choisissent qu'à sa création, aucune valeur en base
		// qu'il faudrait vider, et aucune case cochée est refusé (`Client::cScope.empty`).
		'framework/api/ui/Client.u.php' => ['cScope[]', FALSE],

		// Les types d'événements d'un abonnement aux webhooks ne se choisissent qu'à sa création, aucune
		// valeur en base qu'il faudrait vider, et un envoi sans case cochée est refusé (`Webhook::types.cast`
		// sur la propriété absente, `Webhook::types.empty` sur une liste vide).
		'framework/api/ui/Webhook.u.php' => ['types[]', FALSE],

		// Deux groupes dans ce fichier, et seul `shops[]` porte postEmpty.
		// - `shops[]`, les boutiques où l'offre se vend, colonne `json` non nulle : tout décocher poste la chaîne
		//   vide du champ caché, que l'étape `shops.list` écarte (`Offer.e.php`), et l'offre quitte toutes ses
		//   boutiques.
		// - `periodWeekdays[]` ne sert qu'à dessiner la grille des dates dans le navigateur (`offer.js`) : ce qui
		//   s'enregistre, ce sont les dates cochées, et rien n'est à vider en base.
		'commercialisation/pass/ui/Offer.u.php' => ['shops[]', TRUE],

	];

	/**
	 * Les fichiers qui appellent `checkboxes()` plusieurs fois : `[<appels>, <appels avec postEmpty>]`.
	 * Le booléen de `APPELS` vaut pour le fichier entier, donc un groupe ajouté à un fichier déjà déclaré
	 * passerait sans avoir choisi son régime. Les comptes ne voient pas un `postEmpty` déplacé d'un groupe
	 * à l'autre du même fichier, ni un groupe remplacé par un autre : seul le nom du champ le
	 * distinguerait, et le test ne le lit pas.
	 */
	const GROUPES = [
		'base/structure/ui/ProducerSurvey.u.php' => [2, 0],
		'commercialisation/amap/ui/Contract.u.php' => [2, 0],
		'commercialisation/pass/ui/Offer.u.php' => [2, 1],
		'commercialisation/quotation/ui/Collect.u.php' => [3, 0],
		'commercialisation/selling/ui/Configuration.u.php' => [2, 0],
		'commercialisation/shop/ui/Start.u.php' => [2, 0],
		'internal/communication/ui/Note.u.php' => [2, 0],
		'main/learning/ui/Course.u.php' => [2, 0],
		'main/learning/ui/Date.u.php' => [2, 0],
		'main/learning/ui/EnrollmentQuestion.u.php' => [2, 0],
		'production/aid/ui/Admin.u.php' => [2, 0],
		'production/aid/ui/Aid.u.php' => [2, 0],
		'crop/series/ui/Series.u.php' => [2, 0],
	];

	public function testEveryCheckboxesCallIsDeclared(): void {

		$trouves = $this->scan();

		$this->assertTrue($trouves !== [], 'l\'inventaire ne doit jamais être vide : sans appel trouvé, ce test ne prouve rien');

		$declares = array_keys(self::APPELS);

		// Les deux sens : un fichier qui appelle sans déclarer, et une déclaration qui ne
		// correspond plus à aucun appel.
		$nonDeclares = array_values(array_diff(array_keys($trouves), $declares));
		$perimes = array_values(array_filter(array_diff($declares, array_keys($trouves)), fn(string $fichier) => $this->isInstalled($fichier)));

		$this->assertEquals([], $nonDeclares, 'appels à checkboxes() sans régime déclaré');
		$this->assertEquals([], $perimes, 'régimes déclarés pour un fichier qui n\'appelle plus checkboxes()');

	}

	/** Ce que la déclaration dit de postEmpty doit être ce que le code fait. */
	public function testDeclaredRegimeMatchesTheCode(): void {

		$trouves = $this->scan();
		$ecarts = [];

		foreach($trouves as $fichier => [, $avecPostEmpty]) {

			$postEmpty = ($avecPostEmpty > 0);

			if(array_key_exists($fichier, self::APPELS) === FALSE) {
				continue;
			}

			[, $attendu] = self::APPELS[$fichier];

			if($postEmpty !== $attendu) {
				$ecarts[] = $fichier.' : code '.($postEmpty ? 'postEmpty' : 'sans postEmpty').', déclaré '.($attendu ? 'postEmpty' : 'sans postEmpty');
			}

		}

		$this->assertEquals([], $ecarts, 'la déclaration et le code divergent');

	}

	/** Un groupe de plus, ou un `postEmpty` de plus ou de moins, dans un fichier à plusieurs appels. */
	public function testGroupsAreCounted(): void {

		$trouves = array_filter($this->scan(), fn(array $comptes) => $comptes[0] > 1);
		$ecarts = [];

		foreach($trouves as $fichier => $comptes) {

			if(array_key_exists($fichier, self::GROUPES) === FALSE) {
				$ecarts[] = $fichier.' : '.$comptes[0].' appels dont '.$comptes[1].' avec postEmpty, à déclarer dans GROUPES';
			} else if(self::GROUPES[$fichier] !== $comptes) {
				$ecarts[] = $fichier.' : '.$comptes[0].' appels dont '.$comptes[1].' avec postEmpty, déclaré '.self::GROUPES[$fichier][0].' dont '.self::GROUPES[$fichier][1];
			}

		}

		foreach(array_filter(array_diff(array_keys(self::GROUPES), array_keys($trouves)), fn(string $fichier) => $this->isInstalled($fichier)) as $fichier) {
			$ecarts[] = $fichier.' : déclaré dans GROUPES, n\'appelle plus checkboxes() plusieurs fois';
		}

		$this->assertEquals([], $ecarts, 'un groupe de cases neuf ou retiré choisit son régime (postEmpty ou non), puis GROUPES suit le code : '.implode(' ; ', $ecarts));

	}

	/**
	 * Le package du fichier déclaré est-il installé ? La copie publique du dépôt n'a pas les packages fermés
	 * (`production/aid`, `community/forum`, `main/admin`) : leurs déclarations n'y sont pas périmées, elles n'y
	 * ont pas de fichier.
	 */
	private function isInstalled(string $fichier): bool {
		return \Package::exists(explode('/', $fichier)[1]);
	}

	/**
	 * Les fichiers qui appellent `checkboxes()` : le nombre de leurs appels, et de ceux qui portent `postEmpty`.
	 *
	 * @return array<string, array{int, int}>
	 */
	private function scan(): array {

		$trouves = [];

		foreach($this->getFiles() as $chemin) {

			$code = file_get_contents($chemin);

			if(str_contains($code, 'checkboxes') === FALSE) {
				continue;
			}

			$tokens = token_get_all($code);

			for($i = 0; $i < count($tokens); $i++) {

				// Un appel, et non une mention : `->checkboxes(` — la flèche écarte les
				// commentaires, que `token_get_all()` range en T_COMMENT et ne découpe pas.
				if(
					is_array($tokens[$i]) === FALSE or
					$tokens[$i][0] !== T_STRING or
					$tokens[$i][1] !== 'checkboxes'
				) {
					continue;
				}

				$avant = $i - 1;
				while($avant >= 0 and is_array($tokens[$avant]) and $tokens[$avant][0] === T_WHITESPACE) {
					$avant--;
				}

				if(is_array($tokens[$avant]) === FALSE or $tokens[$avant][0] !== T_OBJECT_OPERATOR) {
					continue;
				}

				$relatif = substr($chemin, strlen(LIME_DIRECTORY) + 1);

				$trouves[$relatif] ??= [0, 0];
				$trouves[$relatif][0]++;

				if($this->hasPostEmpty($tokens, $i)) {
					$trouves[$relatif][1]++;
				}

			}

		}

		return $trouves;

	}

	/** L'appel qui commence au jeton $depart porte-t-il `postEmpty` avant sa parenthèse fermante ? */
	private function hasPostEmpty(array $tokens, int $depart): bool {

		$profondeur = 0;

		for($i = $depart; $i < count($tokens); $i++) {

			$token = $tokens[$i];

			if($token === '(') {
				$profondeur++;
			} else if($token === ')') {
				$profondeur--;
				if($profondeur === 0) {
					return FALSE;
				}
			} else if(is_array($token) and $token[0] === T_CONSTANT_ENCAPSED_STRING and trim($token[1], "'\"") === 'postEmpty') {
				return TRUE;
			}

		}

		return FALSE;

	}

	/** Tous les `.php` du dépôt, hors dépendances. */
	private function getFiles(): array {

		$fichiers = [];

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator(LIME_DIRECTORY, \FilesystemIterator::SKIP_DOTS),
				// ⚠️ `.claude/` est exclu, et ce n'est pas un raccourci : il porte les maquettes et les
				// bancs des chantiers, du PHP qui imite le produit sans en faire partie. Un `mocks.php`
				// de planche y appelle `checkboxes()` pour dessiner un écran, et l'exiger déclaré
				// ferait échouer la suite sur un fichier que personne ne sert et que git ignore.
				fn($courant) => (
					str_contains($courant->getPathname(), '/node_modules') === FALSE and
					str_contains($courant->getPathname(), '/.git') === FALSE and
					str_contains($courant->getPathname(), '/.claude') === FALSE
				)
			)
		);

		foreach($iterator as $fichier) {
			if($fichier->isFile() and $fichier->getExtension() === 'php') {
				$fichiers[] = $fichier->getPathname();
			}
		}

		return $fichiers;

	}

}
?>
