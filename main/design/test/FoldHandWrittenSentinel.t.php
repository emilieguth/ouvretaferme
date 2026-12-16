<?php
namespace design;

/**
 * Test-sentinelle : un pli s'écrit par `\main\DesignUi::getFold()`, sa tête par `getFoldHead()`, et le groupe plié
 * par un lien par `getFoldLinked()`, jamais par un `util-fold` ni un `util-fold-head` écrits à la main. La tête se
 * relève aussi seule : elle s'écrit sans le pli quand c'est un autre élément qui porte util-fold-open, comme une
 * tuile du réglage de l'accueil.
 *
 * La forme du relevé et ce qu'il ne voit pas sont dans `ComponentHandWrittenSentinelTest`. Le rang de grille
 * (`util-fold-row`) a sa propre sentinelle, `FoldSentinel`, et le chevron la sienne, `FoldChevronSentinel`. Le pli
 * créé en JavaScript (`seriesSheet.js`) reste à la relecture.
 *
 * Lancement : dev/test package=design file=FoldHandWrittenSentinel
 */
class FoldHandWrittenSentinelTest extends ComponentHandWrittenSentinelTest {

	const RULE = 'foldHandWritten';

	const WORD = 'util-fold';

	const PATTERN = '/(?<![\w.-])util-fold(?:-head)?(?![\w-])/';

	const MESSAGE = 'pli écrit à la main (le code fait foi : l\'écrire par \\main\\DesignUi::getFold() et getFoldHead(), ou déclarer dans HAND_WRITTEN, avec sa raison, une forme qu\'ils ne rendent pas)';

	const HAND_WRITTEN = [
		// La rubrique de formulaire repliée, sa tête un lien autour du titre : rubricFieldset() porte la forme, dans le cadriciel
		'framework/util/ui/Form.u.php' => 2,
		'production/series/ui/Series.u.php' => 1,
		// Le pli en span, dans une ligne de règlements que des <br /> séparent : un div y ajouterait une ligne vide
		'commercialisation/payment/ui/PaymentTransaction.u.php' => 1,
		// Le total du temps d'une intervention, son chevron entre la durée et le prévu, que getFoldHead() pose en dernier
		'production/planning/ui/TaskDetail.u.php' => 1,
		// La cellule du nom d'une espèce des Récoltes, qui déplie son détail : son chevron suit le nom, sur la première des
		// deux lignes de la cellule, là où getFoldHead() le poserait après la seconde (retour 84)
		'production/planning/ui/HarvestPlant.u.php' => 1,
	];

	public function testDetector(): void {

		$this->assertEquals([2, 3, 4, 5, 10], self::findLines(\dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			$h = '<div class="util-fold">';
			$h .= '<div class="util-fold'.($open ? ' util-fold-open' : '').' mt-2">';
			$h .= "<div class=\"util-block util-fold {$class}\">";
			$classes .= ' util-fold';
			$h .= \main\DesignUi::getFold(\main\DesignUi::getFoldHead($label), $content, $open, 'mt-2');
			$h .= '<button type="button" '.attr('onclick', 'this.closest(".util-fold").classList.toggle("util-fold-open")').'>';
			$h .= '<div class="util-fold-content util-fold-row util-fold-sm-down">';
			$h .= '<style>.util-fold { }</style>';
			$h .= '<button type="button" class="util-fold-head mb-0" '.attr('onclick', 'this.closest(".dashboard-setting-fold").classList.toggle("util-fold-open")').'>';
			// <div class="util-fold">
			PHP), self::PATTERN));

	}

}
?>
