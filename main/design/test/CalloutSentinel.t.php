<?php
namespace design;

/**
 * Test-sentinelle : une note ou un message d'une ligne s'écrit par `\main\DesignUi::getCallout()`, jamais par un
 * `util-info`, un `util-warning`, un `util-todo`, un `util-danger` ni un `util-success` écrits à la main dans un
 * attribut class. La fonction pose la classe du ton, celles du package et les attributs, et rend toujours un div.
 *
 * Le motif ne vise que ces cinq tons : util-block-info et toute classe qui prolonge un ton par un tiret sont
 * d'autres composants. La page du design system est lue aussi, ses démonstrations passant par la
 * fonction, et ses textes citent les tons : le motif ne relève qu'une classe d'une valeur de class, en tête de chaîne
 * ou juste après `class="`, que seules d'autres classes précèdent et suivent, comme celui d'`ActionBarSentinel`. Une
 * classe passée comme valeur à une fonction qui la pose (`'util-info'` seule dans sa chaîne) est relevée aussi, et se
 * déclare. Un texte qui s'ouvre sur un ton et ne porte ensuite que des mots, sans ponctuation jusqu'à sa fin, se lit
 * comme une valeur de class et se relève : la ponctuation qui le coupe l'écarte (« util-todo demande un geste que rien
 * ne presse, une valeur à compléter »).
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Le ton écrit dans une
 * chaîne de JavaScript (`classList.remove('util-info')`) n'est ni en tête de chaîne ni après `class="` : il reste à
 * la relecture, comme un ton que plus de 59 caractères de classes précèdent dans sa valeur.
 *
 * Lancement : dev/test package=design file=CalloutSentinel
 */
class CalloutSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'calloutHandWritten';

	const WORD = 'util-';

	const PATTERN = '/(?:^[\'"]?|class=\\\\?["\'])(?:[\w\s-]{0,59}\s)?\Kutil-(?:info|warning|todo|danger|success)(?![\w-])(?=[\w\s-]*(?:\\\\?"|\\\\?\'(?=[\s>]|$)|$))/';

	const EXCLUDED = [
		'main/main/ui/Design.u.php',
	];

	const MESSAGE = 'note ou message écrit à la main : passer par \\main\\DesignUi::getCallout(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'elle ne rend pas';

	const HAND_WRITTEN = [
		// La classe que la bascule de l'écart de caisse reprend en JavaScript, selon le livre tenu
		'accounting/cash/ui/Transaction.u.php' => 2,
		// L'ouverture et la fermeture passées à getVintage(), qui sert aussi pdf-note dans le PDF du livre
		'accounting/journal/ui/IncomeBook.u.php' => 2,
		// La classe passée à getOperationVatBlock(), qui sert aussi util-block-warning
		'accounting/proof/ui/Proof.u.php' => 1,
		// L'une des deux classes de l'encadré des achats, l'autre étant util-block-info
		'accounting/vat/ui/DeclarationPurchase.u.php' => 1,
		// Les notes sous un graphique, remontées par style="margin-top: -1rem" qu'un tableau d'attributs cacherait à
		// InlineStyleSentinel : à retirer avec leur style par le chantier qui tient commercialisation/selling
		'commercialisation/selling/ui/Analyze.u.php' => 4,
		// La classe passée à getCloseFor(), qui sert aussi sans classe
		'commercialisation/selling/ui/MarketDevice.u.php' => 2,
		// Les tons cités comme valeurs : les renvois « pas pour » de l'index, la classe d'une fiche, la classe passée à
		// QuickInlineUi::linked()
		'main/design/ui/Design.u.php' => 5,
		// Les « + n autres espèces » sous un graphique, remontés par style="margin-top: -1rem" qu'un tableau d'attributs
		// cacherait à InlineStyleSentinel : à retirer avec leur style par le chantier qui tient production/
		'production/plant/ui/Analyze.u.php' => 2,
	];

	/**
	 * Le motif entre par la valeur de class : la classe qu'il relève commence après `\K`, et c'est là que le mot que le
	 * relevé cherche dans les fichiers doit commencer, comme le socle le veut d'une garde arrière.
	 */
	public function testWordFiltersForThePattern(): void {

		$class = strstr(static::PATTERN, '\K');

		$this->assertTrue($class !== FALSE and str_starts_with(substr($class, 2), static::WORD), 'accorder WORD ('.static::WORD.') au début de la classe que PATTERN relève après \K ('.static::PATTERN.'), sans quoi le relevé écarte les fichiers qui l\'écrivent');

	}

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 6, 7], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-info">';
			$h .= '<p id="note" class="hide util-warning mb-0">';
			$attributes = ['class' => 'util-todo'];
			$h .= "<div class=\"util-danger {$class}\">";
			$h .= '<div class="'.$class.' util-success">';
			return $cash ? 'util-info' : 'tone';
			$h .= '<div class="util-block-info">';
			$h .= '<div class="util-warning-light">';
			$t->qs('.util-success > a');
			$h .= s("util-todo demande un geste que rien ne presse, une valeur à compléter");
			$h .= \main\DesignUi::getCallout('danger', s("Vous êtes en retard"));
			// <div class="util-info">
			PHP), self::PATTERN));

	}

}
?>
