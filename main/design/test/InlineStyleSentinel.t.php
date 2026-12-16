<?php
namespace design;

/**
 * Test-sentinelle : un attribut `style` ne porte ni espacement, ni fond d'état, ni couleur de texte, et
 * un écart ne s'écrit pas en `<br>` ni en `&nbsp;` répétés.
 *
 * Une marge haute, un remplissage ou une couleur de fond écrits dans un attribut `style` d'un
 * fichier de présentation refont à la main ce que le socle donne déjà : les marges du composant et
 * les classes `mt-*` et `mb-*` pour l'espacement, l'état du composant pour le fond. Écrit en ligne,
 * l'écart échappe aux feuilles, donc à tout contrôle qui les lit, et il n'est vu qu'en recette.
 * C'est la première forme que borne la piste 2 de la problématique des retours d'interface
 * (retenue le 2026-09-30) : une forme lisible sans juger le sens, refusée avant la
 * recette.
 *
 * La règle d'origine ne lit que trois propriétés, `margin-top`, `padding` et ses côtés,
 * `background-color`. `width` et `grid-column`, souvent calculés par le PHP, restent hors des règles,
 * comme toute propriété autre que celles-là et la couleur du texte : `style="` seul compte 898
 * attributs et ne mordrait sur rien.
 *
 * L'existant est déclaré fichier par fichier, en nombre, et ne peut que baisser. Il est pris sur
 * `origin/main` à `d7f3203fd` le 2026-10-01, jamais sur l'arbre de travail :
 * `git grep -oE 'style="[^"]*(margin-top|padding|background-color)' origin/main -- '*.u.php' '*.v.php'`
 * rend 257 attributs dans 60 fichiers. Seuls les fichiers que git suit sont lus
 * (`\dev\SentinelLib::getFiles()`), donc deux postes alignés sur le même commit rendent le même
 * verdict.
 *
 * Trois règles s'y ajoutent, chacune déclarée à part, et prises sur `origin/main` à `9b671e1c8` le
 * 2026-10-27 :
 * - `color` en tête d'un attribut `style` ou après un `;`, donc la couleur du texte et pas celle d'un
 *   fond ou d'une bordure, que les classes `color-*` portent :
 *   `git grep -o -P 'style="(?:[^"]*;)?\s*color\s*:' 9b671e1c8 -- '*.u.php' '*.v.php'` rend 94
 *   attributs dans 32 fichiers ;
 * - deux `<br>` ou plus qui se suivent, espaces et `<br/>` compris, comptés une fois par suite : un
 *   écart entre deux blocs que la marge d'un bloc donne déjà :
 *   `git grep -o -P '(?:<br ?/?>\s*){2,}' 9b671e1c8 -- '*.u.php' '*.v.php'` rend 53 suites dans 17
 *   fichiers ;
 * - deux `&nbsp;` ou plus qui se suivent, espaces compris, comptés une fois par suite : un écart
 *   horizontal qu'une classe `ml-*` ou `mr-*` donne déjà :
 *   `git grep -o -P '(?:&nbsp;\s*){2,}' 9b671e1c8 -- '*.u.php' '*.v.php'` rend 48 suites dans 23
 *   fichiers.
 * Un courriel et l'en-tête d'un PDF ne lisent aucune feuille : leur couleur, leurs `<br>` et leurs
 * `&nbsp;` ne peuvent s'y poser qu'en ligne, et leur déclaration le dit.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un attribut dont la valeur arrive par une variable (`style="'.$style.'"`), ou posé par un tableau
 *   d'attributs (`'style' => '…'`) ;
 * - deux `<br>` ou deux `&nbsp;` séparés par une concaténation (`'<br>'.$texte.'<br>'`) ou par un
 *   saut de ligne du source ;
 * - un attribut écrit entre guillemets échappés dans une chaîne à guillemets doubles ;
 * - une couleur de fond légitime parce qu'elle est une donnée (la couleur d'une espèce, d'un
 *   thème) : elle se compte comme les autres, et c'est la déclaration du fichier qui la porte.
 *
 * Lancement : dev/test package=design file=InlineStyleSentinel
 */
class InlineStyleSentinelTest extends \dev\SentinelTest {

	const RULE = 'inlineStyle';

	const DECLARED = [
		'accounting/bank/ui/Cashflow.u.php' => 3,
		'accounting/financialYear/ui/Fec.u.php' => 1,
		'accounting/journal/ui/JournalCode.u.php' => 3,
		'accounting/proof/ui/Mail.u.php' => 2,
		'accounting/taxReturn/ui/Pdf.u.php' => 1,
		'base/mail/ui/Contact.u.php' => 1,
		// L'écart sous la phrase du bloc « Règlement » d'un courriel de commande : un courriel ne lit aucune feuille de style
		'base/mail/ui/Customize.u.php' => 1,
		'base/mail/ui/Internal.u.php' => 2,
		'base/reference/ui/PlantFamily.u.php' => 1,
		// La palette d'une carte « Personnalisez l'apparence », les couleurs du site ou de la boutique de la structure
		'main/main/ui/Customize.u.php' => 1,
		'main/main/ui/MailBlock.u.php' => 45,
		'main/main/ui/MailSoftware.u.php' => 2,
		'main/main/ui/MailStructure.u.php' => 12,
		'base/media/ui/LearningQuiz.u.php' => 1,
		'base/structure/ui/Admin.u.php' => 5,
		'base/product/ui/Csv.u.php' => 1,
		'base/product/ui/Product.u.php' => 1,
		'commercialisation/selling/ui/Analyze.u.php' => 4,
		// La couleur d'un groupe de clients, choisie par la structure : aucune classe ne peut la porter
		'commercialisation/selling/ui/Campaign.u.php' => 1,
		'commercialisation/selling/ui/Customer.u.php' => 3,
		'commercialisation/selling/ui/Item.u.php' => 1,
		'commercialisation/selling/ui/Sale.u.php' => 1,
		'commercialisation/shop/ui/Customize.u.php' => 2,
		'commercialisation/shop/ui/Open.u.php' => 3,
		'commercialisation/shop/ui/Point.u.php' => 2,
		'internal/communication/ui/WebinaireSubscription.u.php' => 2,
		'main/admin/ui/Statistic.u.php' => 2,
		'main/design/ui/Design.u.php' => 26,
		'main/website/ui/Customize.u.php' => 3,
		'production/map/ui/Plan.u.php' => 1,
		// La couleur de chaque action sur la barre des interventions de la fiche de temps : une donnée de la
		// structure, comme le rond de `work/ui/Action.u.php` (R-Retours-0410-soir, R2).
		'production/plant/ui/Analyze.u.php' => 2,
		'production/plant/ui/Plant.u.php' => 1,
		'production/plant/ui/VarietyRating.u.php' => 1,
		'production/sequence/ui/Flow.u.php' => 1,
		'production/sequence/ui/Sequence.u.php' => 1,
		'production/series/ui/Series.u.php' => 2,
		'production/work/ui/Action.u.php' => 1,
	];

	const RULE_COLOR = 'inlineColor';

	const PATTERN_COLOR = '/style="(?:[^"]*;)?\s*color\s*:/';

	const DECLARED_COLOR = [
		'accounting/financialYear/ui/FinancialYear.u.php' => 2,
		'connector/pdp/view/index.v.php' => 1,
		// L'en-tête que Puppeteer répète sur chaque page, qui ne voit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'accounting/taxReturn/ui/Pdf.u.php' => 4,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'base/mail/ui/Internal.u.php' => 2,
		'base/product/ui/Product.u.php' => 1,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'base/user/ui/User.u.php' => 1,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'commercialisation/amap/ui/Mail.u.php' => 2,
		'commercialisation/catalog/ui/Offer.u.php' => 1,
		'commercialisation/quotation/ui/Region.u.php' => 2,
		'commercialisation/selling/ui/Analyze.u.php' => 2,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'community/forum/ui/Notice.u.php' => 4,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'community/project/ui/Reminder.u.php' => 3,
		'internal/communication/ui/WebinaireSubscription.u.php' => 1,
		'main/design/ui/Design.u.php' => 9,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'main/main/ui/MailBlock.u.php' => 28,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'main/main/ui/MailSoftware.u.php' => 4,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : la couleur ne s'y pose qu'en ligne.
		'main/main/ui/MailStructure.u.php' => 7,
		// Le glisser de la frise (flow.js) relit la couleur en ligne de la piste et de la pastille pour en peindre le fantôme.
		'production/sequence/ui/Flow.u.php' => 2,
		'production/sequence/ui/Sequence.u.php' => 1,
		'production/series/ui/Cultivation.u.php' => 1,
	];

	const RULE_BREAK = 'doubleBreak';

	const PATTERN_BREAK = '/(?:<br ?\/?>\s*){2,}/';

	const DECLARED_BREAK = [
		'connector/stripe/ui/CashPartner.u.php' => 2,
		'accounting/company/ui/AccountingHelp.u.php' => 1,
		'accounting/company/ui/Company.u.php' => 1,
		'accounting/financialYear/ui/FinancialYear.u.php' => 10,
		'accounting/preaccounting/ui/Preaccounting.u.php' => 1,
		'base/mail/ui/Contact.u.php' => 1,
		'base/mail/view/contact.v.php' => 1,
		'base/structure/ui/Invite.u.php' => 14,
		// Deux des trois suites sont dans un courriel, que seule une ligne vide écarte, le client de messagerie ne
		// lisant aucune feuille.
		'base/user/ui/User.u.php' => 3,
		'commercialisation/payment/view/public.v.php' => 2,
		'commercialisation/shop/ui/Basket.u.php' => 3,
		'connector/sumup/view/public.v.php' => 1,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : l'écart ne s'y pose qu'en ligne.
		'main/learning/ui/DateEnrollment.u.php' => 1,
		'main/main/view/account.v.php' => 1,
		'main/main/view/error.v.php' => 4,
	];

	const RULE_SPACE = 'doubleSpace';

	const PATTERN_SPACE = '/(?:&nbsp;\s*){2,}/';

	const DECLARED_SPACE = [
		'accounting/bank/ui/Annotation.u.php' => 1,
		'accounting/thirdParty/ui/Csv.u.php' => 1,
		'base/user/view/signUp.v.php' => 1,
		'commercialisation/amap/ui/Widget.u.php' => 2,
		'commercialisation/payment/ui/Wallet.u.php' => 1,
		'commercialisation/selling/ui/Order.u.php' => 2,
		'commercialisation/shop/ui/Date.u.php' => 3,
		'main/design/ui/Design.u.php' => 1,
		// Un courriel, dont le client de messagerie ne lit aucune feuille : l'écart ne s'y pose qu'en ligne.
		'main/main/ui/MailBlock.u.php' => 1,
		'production/planning/ui/Tab.u.php' => 2,
		'production/plant/ui/Analyze.u.php' => 5,
		'production/sequence/ui/Flow.u.php' => 2,
		'production/sequence/ui/Sequence.u.php' => 1,
		'production/series/ui/Comment.u.php' => 1,
		'production/series/ui/Task.u.php' => 1,
		'production/toolbox/ui/Density.u.php' => 2,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isPresentation($file) === FALSE) {
				continue;
			}

			$lines = explode("\n", file_get_contents($path));

			$this->addFound(self::RULE, $file, self::findInlineStyle($lines));
			$this->addFound(self::RULE_COLOR, $file, self::findPattern($lines, self::PATTERN_COLOR));
			$this->addFound(self::RULE_BREAK, $file, self::findPattern($lines, self::PATTERN_BREAK));
			$this->addFound(self::RULE_SPACE, $file, self::findPattern($lines, self::PATTERN_SPACE));

		}

	}

	/**
	 * Une ligne est relevée autant de fois qu'elle porte d'attributs fautifs. Un attribut qui cumule
	 * deux des propriétés compte une fois.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findInlineStyle(array $lines): array {

		return self::findPattern($lines, '/style="[^"]*(?:margin-top|padding|background-color)/');

	}

	/**
	 * Une ligne est relevée autant de fois que le motif y trouve de correspondances.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findPattern(array $lines, string $pattern): array {

		$found = [];

		foreach($lines as $position => $line) {

			$count = preg_match_all($pattern, $line);

			for($i = 0; $i < $count; $i++) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$lines = explode("\n", <<<'HTML'
			<div style="margin-top: 1rem">
			<div style="color: red; padding-left: 0"> <span style="background-color: var(--muted)">
			<div style="width: 50%"> <div style="grid-column: span 2">
			<div class="padding" style="margin-bottom: 1rem">
			<div style="margin-top: 0; padding: 0">
			HTML);

		$this->assertEquals([1, 2, 2, 5], self::findInlineStyle($lines));

		$lines = explode("\n", <<<'HTML'
			<span style="color: var(--muted)">
			<span style="font-weight: bold; color:red"> <span style="display: block;color: white">
			<span style="background-color: white"> <span style="border-color: red">
			<span class="color-muted"> <span style="--color: red">
			HTML);

		$this->assertEquals([1, 2, 2], self::findPattern($lines, self::PATTERN_COLOR));

		$lines = explode("\n", <<<'HTML'
			$h .= 'Texte<br><br>';
			$h .= 'Texte<br/> <br />'; $h .= '<br><br><br>';
			$h .= 'Texte<br>suite<br>';
			$h .= 'Texte<br/>';
			HTML);

		$this->assertEquals([1, 2, 2], self::findPattern($lines, self::PATTERN_BREAK));

		$lines = explode("\n", <<<'HTML'
			$h .= 'A&nbsp;&nbsp;B';
			$h .= 'A&nbsp;&nbsp;&nbsp;B&nbsp;&nbsp;C';
			$h .= 'A&nbsp;B';
			$h .= 'A&nbsp; &nbsp;B';
			$h .= 'A&nbsp; B';
			HTML);

		$this->assertEquals([1, 2, 2, 4], self::findPattern($lines, self::PATTERN_SPACE));

	}

	public function testInlineColor(): void {
		$this->assertRatchet(self::RULE_COLOR, self::DECLARED_COLOR, 'color dans un attribut style (le code fait foi : une couleur de texte se pose par une classe color-* ou un jeton de la feuille du composant ; seuls un courriel et l\'en-tête d\'un PDF, qui ne lisent aucune feuille, la gardent en ligne et se déclarent avec cette raison)');
	}

	public function testDoubleBreak(): void {
		$this->assertRatchet(self::RULE_BREAK, self::DECLARED_BREAK, '<br> enchaînés (le code fait foi : un écart entre deux blocs se pose par la marge d\'un bloc ou une classe mt-* ou mb-* ; seul un courriel, qui ne lit aucune feuille, le garde et se déclare avec cette raison)');
	}

	public function testDoubleSpace(): void {
		$this->assertRatchet(self::RULE_SPACE, self::DECLARED_SPACE, '&nbsp; répétés (le code fait foi : un écart horizontal se pose par une classe ml-* ou mr-*, ou par le gap du conteneur ; seul un courriel, qui ne lit aucune feuille, le garde et se déclare avec cette raison)');
	}

	public function testInlineStyle(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'margin-top, padding ou background-color dans un attribut style (le code fait foi : l\'espacement se pose par la marge du composant ou une classe mt-* ou mb-*, le fond par l\'état du composant, et un fichier neuf ne se déclare pas)');
	}

}
?>
