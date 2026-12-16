<?php
namespace design;

/**
 * Test-sentinelle : le contour rouge `btn-outline-danger` ne se pose que sur le geste d'une alerte.
 *
 * L'orange et le rouge sont réservés aux alertes (skill `ui`, « L'orange et le rouge sont réservés
 * aux alertes ») : le rouge d'un bouton reprend le ton du bloc qui l'entoure (décidé le
 * 2026-10-28). La corbeille en icône seule d'une ligne est un contour noir, et seul le geste qui dit
 * « Supprimer » en toutes lettres prend le contour rouge, avec sa confirmation par `data-confirm`
 * (`Design.u.php`, `buttonsUsage()`, décidé le 2026-12-01).
 *
 * Ce qui se lit dans le code est la méthode qui pose le contour : il y est admis quand elle pose
 * aussi un bloc rouge (`ALERT`), ou sur une balise écrite en clair qui porte `data-confirm` et dont
 * le texte visible commence par « Supprimer » (`isNamedDelete()`). Tout autre cas se déclare par
 * fichier et méthode, avec sa raison, dans `DECLARED` ; une vue sans méthode se déclare sous la
 * clé `-`. « Dans un panneau de suppression » ne se reconnaît pas : `DesignUi::getDeletePanel()`
 * porte son bouton en pied, ou sous ses champs dans le corps quand des champs décident du geste, et
 * `data-confirm` est aussi bien sur une corbeille que sur le geste d'une alerte.
 *
 * Seuls les fichiers de présentation que git suit sont lus (`\dev\SentinelLib::getFiles()`). Un
 * commentaire ne compte pas.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe composée (`'btn-outline-'.$tone`), qui ne porte pas le mot en entier ;
 * - un « Supprimer » dont la classe arrive en argument, dont le libellé suit une icône ou une
 *   balise, dont la balise s'ouvre plus de 30 jetons avant la classe, ou dont la balise se ferme
 *   autrement que par `">` (`data-waiter>`) : le cas se déclare ;
 * - un bloc rouge posé par la méthode appelante, la classe arrivant en argument ;
 * - un bloc rouge posé par une aide (`getWeigh('danger', …)`), dont la classe ne s'écrit pas en
 *   clair : le cas se déclare ;
 * - une vue sans méthode, jugée d'un seul bloc quelles que soient ses fonctions anonymes ;
 * - le nom d'une classe cité dans une phrase traduite, qui compte comme une pose ou un marqueur ;
 * - `btn-outline-warning`, dont les alertes n'ont pas toutes un bloc autour : savoir qu'un orange
 *   signale une anomalie est un sens, pas une forme.
 *
 * Lancement : dev/test package=design file=AlertOutlineSentinel
 */
class AlertOutlineSentinelTest extends \dev\SentinelTest {

	const RULE = 'alertOutline';

	const ALERT = [
		'util-block-danger',
		'util-weigh-danger',
		"getAccentCard('danger'",
	];

	const REMOVE_ROW = "croix qui retire une ligne saisie du formulaire sans rien écrire, forme arbitrée le 2026-10-25 (skill ui, « L'orange et le rouge sont réservés aux alertes »)";

	const DECLARED = [
		'accounting/bank/ui/Cashflow.u.php:getOperationLineForAttachment' => self::REMOVE_ROW,
		'accounting/company/ui/AccountingHelp.u.php:getYearRow' => self::REMOVE_ROW,
		'accounting/financialYear/ui/ResultAllocation.u.php:getLine' => self::REMOVE_ROW,
		'accounting/financialYear/ui/ResultAllocation.u.php:getRowTemplate' => self::REMOVE_ROW,
		'accounting/journal/ui/OperationWrite.u.php:getProofChosen' => "poubelle qui laisse de côté le fichier choisi, rien ne s'écrit avant l'enregistrement de l'écriture ; la poubelle plutôt que la croix, arbitrée le 2026-11-12",
		'base/product/ui/Product.u.php:getPriceStepRow' => self::REMOVE_ROW,
		'base/structure/ui/CommunityStart.u.php:getSectionRow' => self::REMOVE_ROW,
		'commercialisation/amap/ui/Configuration.u.php:getDutyLine' => self::REMOVE_ROW,
		'commercialisation/amap/ui/Configuration.u.php:getMembershipPriceLine' => self::REMOVE_ROW,
		'commercialisation/selling/ui/Campaign.u.php:getAttachmentField' => self::REMOVE_ROW,
		'commercialisation/selling/ui/Stall.u.php:getKeypadSheet' => "corbeille qui retire du panier de l'étal la ligne ouverte, rien ne s'écrit avant « Ajouter les produits » ; la corbeille en contour rouge à la suite du nom, arbitrée le 2026-11-30",
		'community/forum/ui/Post.u.php:getReply' => self::REMOVE_ROW,
		'main/design/ui/Design.u.php:actionCards' => "contour du ton sous le tampon d'une carte à geste, qui reprend le rouge de la carte",
		'main/design/ui/Design.u.php:buttonsUsage' => "énoncé de la convention, qui nomme la classe du geste qui dit Supprimer en toutes lettres et la passe en argument à sa démonstration",
		'main/design/ui/Design.u.php:dragFormRows' => self::REMOVE_ROW,
		'main/design/ui/Design.u.php:onboarding' => self::REMOVE_ROW,
		'main/learning/ui/CourseStart.u.php:getLessonRow' => self::REMOVE_ROW,
		'main/learning/ui/DateSequence.u.php:getRow' => self::REMOVE_ROW,
		'main/learning/ui/EnrollmentQuestion.u.php:getChoice' => self::REMOVE_ROW,
		'main/learning/ui/Objective.u.php:getRow' => self::REMOVE_ROW,
		'main/learning/ui/Question.u.php:getChoice' => self::REMOVE_ROW,
		'production/series/ui/Series.u.php:getDuplicateRemove' => self::REMOVE_ROW,
		'production/toolbox/ui/CompositionStart.u.php:getFormula' => self::REMOVE_ROW,
	];

	public function init() {

		foreach($this->getPhpTokens(['btn-outline-danger']) as $file => $tokens) {

			if(self::isPresentation($file) === FALSE) {
				continue;
			}

			foreach(self::findOutline($tokens) as $method => $line) {
				$this->addFoundKey(self::RULE, $file, $method, $line);
			}

		}

	}

	/**
	 * Les méthodes qui posent `btn-outline-danger` sans bloc rouge, avec la ligne de la première
	 * pose. Une fonction anonyme appartient à la méthode qui la porte, et une méthode peut porter un
	 * mot réservé pour nom (`list()`, `switch()`), que le jeton ne range pas en `T_STRING`.
	 *
	 * @return array<string, int>
	 */
	private static function findOutline(array $tokens): array {

		$methods = [];

		foreach($tokens as $i => [$type]) {

			if(
				$type === T_FUNCTION and
				preg_match('/^\w+$/', $tokens[$i + 1][1] ?? '') === 1
			) {

				$open = $i;
				while(($tokens[$open][0] ?? '{') !== '{' and $tokens[$open][0] !== ';') {
					$open++;
				}

				if($tokens[$open][0] === '{') {
					$methods[] = [$tokens[$i + 1][1], $open, \dev\SentinelLib::getClosing($tokens, $open)];
				}

			}

		}

		$found = [];

		foreach($tokens as $i => [$type, $text, $line]) {

			if(
				in_array($type, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_INLINE_HTML], TRUE) === FALSE or
				preg_match('/(?<![\w-])btn-outline-danger(?![\w-])/', $text) === 0
			) {
				continue;
			}

			$name = '-';
			$start = 0;
			$end = count($tokens) - 1;

			foreach($methods as [$methodName, $methodStart, $methodEnd]) {

				if($i > $methodStart and $i < $methodEnd) {
					[$name, $start, $end] = [$methodName, $methodStart, $methodEnd];
				}

			}

			if(
				array_key_exists($name, $found) or
				self::isNamedDelete($tokens, $i) or
				self::hasAlert($tokens, $start, $end)
			) {
				continue;
			}

			$found[$name] = $line;

		}

		return $found;

	}

	/**
	 * La pose du jeton `$i` est-elle le geste qui dit « Supprimer » en toutes lettres ? La balise
	 * s'ouvre dans les 30 jetons qui précèdent la classe, souvent avant un `post-id` concaténé, se
	 * ferme par `">`, porte `data-confirm`, et son texte, lu jusqu'à la fermeture de la balise,
	 * commence par « Supprimer », écrit en clair ou par `s()`. Une icône seule ne l'est jamais.
	 */
	private static function isNamedDelete(array $tokens, int $i): bool {

		$text = $tokens[$i][1];
		$position = strpos($text, 'btn-outline-danger');
		$first = max(0, $i - 30);

		$before = implode('', array_column(array_slice($tokens, $first, $i - $first), 1)).substr($text, 0, $position);
		$after = substr($text, $position).implode('', array_column(array_slice($tokens, $i + 1, 60), 1));

		$open = strrpos($before, '<');

		if($open === FALSE) {
			return FALSE;
		}

		$code = substr($before, $open).$after;

		if(preg_match('#^(<[a-z][^<]*?)">(.*?)</(?:a|button)>#su', $code, $match) === 0) {
			return FALSE;
		}

		return (
			str_contains($match[1], 'data-confirm="') and
			preg_match('/^[\s\'".]*(?:s\(\s*["\'])?Supprimer/u', $match[2]) === 1
		);

	}

	private static function hasAlert(array $tokens, int $start, int $end): bool {

		$code = implode('', array_column(array_slice($tokens, $start, $end - $start + 1), 1));

		foreach(self::ALERT as $alert) {

			if(str_contains($code, $alert)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public function testDetectors(): void {

		$tokens = \dev\SentinelLib::getTokens(<<<'PHP'
			<?php
			class A {
				public function ordinary() {
					// btn-outline-danger dans un commentaire ne compte pas
					return '<a class="btn btn-outline-danger">'.'<a class="btn btn-outline-danger">';
				}
				public function alert() {
					$h = '<div class="util-block-danger">';
					return $h.'<a class="btn btn-outline-danger">';
				}
				public function card() {
					return $this->getAccentCard('danger', '<a class="btn btn-sm btn-outline-danger">');
				}
				public function other() {
					return '<a class="btn btn-outline-danger-light btn-outline-primary">';
				}
				public function closure() {
					return array_map(fn($e) => '<a class="btn btn-outline-danger">', []);
				}
				public function list() {
					return '<a class="btn btn-outline-danger">';
				}
				public function namedDelete() {
					return '<a href="#" class="btn btn-outline-danger" data-confirm="'.s("Supprimer ?").'">'.s("Supprimer").'</a>';
				}
				public function namedDeleteInline() {
					return '<button class="btn btn-outline-danger" data-confirm="Supprimer ?">Supprimer la vente</button>';
				}
				public function namedWithoutConfirm() {
					return '<a href="#" class="btn btn-outline-danger">'.s("Supprimer").'</a>';
				}
				public function iconDelete() {
					return '<a href="#" class="btn btn-outline-danger" data-confirm="'.s("Supprimer ?").'">'.\Asset::icon('trash').'</a>';
				}
				public function otherLabel() {
					return '<a href="#" class="btn btn-outline-danger" data-confirm="'.s("Annuler ?").'">'.s("Annuler").'</a>';
				}
				public function namedDeleteSplit($eSale) {
					return '<a data-ajax="/selling/sale:doDelete" post-id="'.$eSale['id'].'" class="btn btn-outline-danger" data-confirm="'.s("Supprimer ?").'">'.s("Supprimer").'</a>';
				}
				public function iconThenLabel() {
					return '<a href="#" class="btn btn-outline-danger" data-confirm="'.s("Supprimer ?").'" data-waiter>'.\Asset::icon('trash').'<span>'.s("Supprimer").'</span></a>';
				}
			}
			PHP);

		$this->assertEquals(['ordinary' => 5, 'closure' => 18, 'list' => 21, 'namedWithoutConfirm' => 30, 'iconDelete' => 33, 'otherLabel' => 36, 'iconThenLabel' => 42], self::findOutline($tokens));

	}

	public function testAlertOutline(): void {
		$this->assertDeclared(self::RULE, self::DECLARED, 'btn-outline-danger hors d\'une méthode qui pose un bloc rouge et hors du geste qui dit « Supprimer » en toutes lettres avec data-confirm (le code fait foi : la corbeille en icône seule d\'une ligne prend btn-outline-primary avec data-confirm, le rouge ne reprend que le ton d\'une alerte ; une croix de retrait d\'une ligne saisie se déclare ici avec sa raison)');
	}

}
?>
