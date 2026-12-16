<?php
namespace learning;

/**
 * Le diagnostic de positionnement d'un réseau (`DiagnosticLib`) sur sa page publique : l'accueil, une
 * étape par écran avec sa barre et « Retour », le résultat et la demande d'échange ; puis ce que le
 * réseau en lit, sur la fiche d'une inscription, dans la liste des inscrits et dans son e-mail.
 *
 * Les questions sont celles du questionnaire de C4C Consulting (version 14), mots compris, sauf ce que
 * la planche du 2026-12-13 a adapté : « Seul·e », « Autre » suivi de son champ, la légende de la grille
 * en fiche, et des points clés écrits en phrases.
 */
class DiagnosticUi {

	public function __construct(
		protected \structure\Structure $eStructureCommunity = new \structure\Structure(),
		protected \structure\Community $eCommunity = new \structure\Community()
	) {
		\Asset::css('main', 'onboarding.css');
		\Asset::css('learning', 'learning.css');
		\Asset::js('learning', 'diagnostic.js');
	}

	public static function url(\structure\Community $eCommunity): string {
		return \structure\CommunityUi::url($eCommunity).'/diagnostic';
	}

	public static function urlResult(\structure\Community $eCommunity): string {
		return self::url($eCommunity).'/resultat';
	}

	public static function urlCall(\structure\Community $eCommunity): string {
		return self::url($eCommunity).'/echange';
	}

	/**
	 * Les textes de chaque question : le surtitre de l'étape, la question, les options dans l'ordre de
	 * leurs points (les points de `DiagnosticLib`), et les lignes d'une grille.
	 *
	 * @return array{block: string, title: string, options?: string[], rows?: string[], hint?: string}
	 */
	public static function getQuestion(string $step): array {

		$situation = s("Une petite mise en situation");
		$dontKnow = s("Je ne sais pas");

		return match($step) {
			'Q1' => [
				'block' => s("Votre situation"),
				'title' => s("Votre situation"),
			],
			'Q3' => [
				'block' => s("Vos pratiques actuelles"),
				'title' => s("Aujourd’hui, comment utilisez-vous les documents comptables de votre exploitation (bilan, compte de résultat) ?"),
				'options' => [
					s("Je les reçois, mais j’ai du mal à les comprendre"),
					s("Je regarde surtout le résultat de l’année"),
					s("Je sais repérer les grandes lignes du bilan et du compte de résultat"),
					s("J’utilise régulièrement l’EBE et d’autres chiffres pour suivre mon exploitation"),
					s("Je compare mes résultats d’une année sur l’autre pour voir comment ça évolue"),
					s("Je m’appuie sur mes chiffres pour préparer mes projets et mes décisions"),
				],
			],
			'Q4' => [
				'block' => s("Vos pratiques actuelles"),
				'title' => s("Comment suivez-vous aujourd’hui la situation de votre exploitation ?"),
				'hint' => s("Plusieurs réponses possibles."),
				'options' => [
					s("Je n’utilise pas d’outil particulier"),
					s("Je m’appuie surtout sur la comptabilité de fin d’année"),
					s("Je suis mes recettes, mes dépenses et mon compte bancaire"),
					s("Je prévois mes entrées et mes sorties d’argent à l’avance (plan de trésorerie)"),
					s("Je calcule ce que chaque production rapporte après ses dépenses directes (marge brute)"),
					s("Je calcule ce que me coûte chaque production, frais généraux compris (coût de production)"),
					s("Je teste des hypothèses : et si le prix baisse ? et si les charges augmentent ?"),
					s("J’ai quelques chiffres clés que je suis régulièrement (tableau de bord)"),
					s("Autre"),
				],
			],
			'TB' => [
				'block' => s("Votre aisance avec le tableur"),
				'title' => s("Avec un tableur (Excel, LibreOffice Calc…), que savez-vous faire aujourd’hui ?"),
				'options' => [
					s("Je n’en utilise pas, ou presque pas (ouvrir un fichier, lire des chiffres)"),
					s("Je fais des additions, des pourcentages et des formules simples"),
					s("Je construis des tableaux avec des formules liées (totaux, calcul d’une marge ligne par ligne)"),
				],
			],
			'Q7' => [
				'block' => s("Ce que vous savez faire"),
				'title' => s("Pour chaque ligne, indiquez ce que vous savez faire aujourd’hui."),
				'rows' => [
					s("Lire et comprendre mon bilan (ce que je possède, ce que je dois) et mon compte de résultat (ce que j’ai vendu, ce que j’ai dépensé)"),
					s("Retrouver mon EBE et comprendre ce qu’il m’indique"),
					s("Faire la différence entre le résultat, l’EBE et l’argent réellement disponible (trésorerie)"),
					s("Prévoir mes entrées et sorties d’argent, mois par mois, sur 12 mois (plan de trésorerie)"),
					s("Calculer et comparer ce que rapporte chacune de mes productions après ses dépenses directes (marges brutes)"),
				],
			],
			'VM' => [
				'block' => $situation,
				'title' => s("Vous comparez deux productions (par hectare ou par animal). La production A génère 500 € de ventes et 380 € de dépenses directes (semences, aliments, soins…). La production B génère 400 € de ventes et 250 € de dépenses directes. Laquelle vous laisse le plus d’argent une fois ces dépenses payées ?"),
				'options' => [s("Production A"), s("Production B"), s("Les deux rapportent autant"), $dontKnow],
			],
			'V2' => [
				'block' => $situation,
				'title' => s("À la fin de l’année, votre comptable vous annonce un bon résultat. Pourtant, votre compte en banque a baissé. Comment est-ce possible ?"),
				'options' => [
					s("Le comptable a sûrement fait une erreur"),
					s("Vous avez remboursé des emprunts pendant l’année"),
					s("Le résultat n’est pas de l’argent en poche : emprunts remboursés, retraits personnels ou stocks achetés peuvent avoir absorbé l’argent"),
					s("C’est impossible : un bon résultat fait forcément monter le compte"),
					$dontKnow,
				],
			],
			'TB2' => [
				'block' => $situation,
				'title' => s("Dans ce tableau de trésorerie, la cellule E2 doit afficher le solde de fin de mois. Quelle formule faut-il y saisir ?"),
				'options' => ['= B2 + C2 + D2', '= B2 + C2 - D2', '= B2 - C2 - D2', '= C2 - D2', $dontKnow],
			],
			'QA' => [
				'block' => s("Ce que vous savez faire pour aller plus loin"),
				'title' => s("Pour chaque ligne, indiquez ce que vous savez faire aujourd’hui."),
				'rows' => [
					s("Savoir si mon exploitation dégage assez d’argent pour rembourser mes emprunts"),
					s("Mesurer ce que va changer un investissement (matériel, bâtiment, cheptel…) sur mes comptes"),
					s("Calculer le prix de vente minimum pour ne pas perdre d’argent, en tenant compte de tous mes coûts"),
					s("Tester des hypothèses (prix, charges, rendements) pour voir leur effet sur mes résultats"),
					s("Construire quelques chiffres clés pour suivre mon exploitation (tableau de bord)"),
					s("Comparer mes résultats réels à ce que j’avais prévu et adapter mes décisions"),
				],
			],
			'V7' => [
				'block' => $situation,
				'title' => s("Une année, vos prix de vente baissent de 10 %, alors que vos dépenses restent les mêmes. Que devient ce qu’il vous reste une fois toutes les dépenses payées (votre résultat) ?"),
				'options' => [s("Il baisse de 10 %"), s("Il baisse beaucoup plus que 10 %"), s("Il ne bouge presque pas"), $dontKnow],
			],
			'Q5' => [
				'block' => s("Vos préoccupations"),
				'title' => s("Parmi ces préoccupations, lesquelles voudriez-vous traiter en priorité ?"),
				'hint' => s("Deux réponses au plus."),
				'options' => [
					s("Savoir ce qu’il me reste vraiment pour vivre, une fois les charges et les emprunts payés"),
					s("Savoir ce que chaque production me rapporte vraiment, alors que mes charges augmentent"),
					s("Voir venir les mois où l’argent manque, avant d’être en difficulté"),
					s("Savoir si je peux investir et rembourser mes emprunts sans me mettre en danger"),
					s("Comprendre mes comptes pour échanger d’égal à égal avec ma banque et mon comptable"),
					s("Savoir à partir de quel prix je perds de l’argent, et mesurer l’effet d’un aléa (sécheresse, maladie, baisse de prix) avant qu’il arrive"),
					s("Préparer une installation, une reprise ou une transmission avec des chiffres solides"),
					s("Autre"),
				],
			],
		};

	}

	/**
	 * Les trois listes de Q1, leur libellé et leurs options.
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	public static function getSituation(): array {

		return [
			'Q1a' => [s("Votre situation professionnelle"), [s("Chef(fe) d’exploitation"), s("Associé(e) exploitant(e)"), s("Conjoint(e) collaborateur(trice)"), s("Aide familial(e)"), s("Cotisant(e) de solidarité"), s("Je prépare mon installation"), s("Autre situation")]],
			'Q1b' => [s("Depuis combien de temps participez-vous à la gestion de l’exploitation ?"), [s("Je suis en cours d’installation"), s("Moins de 3 ans"), s("Entre 3 et 5 ans"), s("Entre 5 et 10 ans"), s("Plus de 10 ans")]],
			'Q1c' => [s("Votre production principale"), [s("Grandes cultures"), s("Élevage"), s("Maraîchage"), s("Arboriculture"), s("Viticulture"), s("Polyculture-élevage"), s("Autre production")]],
		];

	}

	public static function getLevels(): array {
		return [0 => s("Pas encore"), 1 => s("Avec de l’aide"), 2 => s("Seul·e")];
	}

	public static function getDomains(): array {

		return [
			'doc' => s("Lire ses documents comptables"),
			'tre' => s("Prévoir sa trésorerie"),
			'mar' => s("Comparer ses marges"),
			'cout' => s("Connaître ses coûts et son prix de vente minimum"),
			'fin' => s("Analyser sa situation financière et ses emprunts"),
			'sim' => s("Tester des hypothèses pour décider"),
			'pil' => s("Suivre son exploitation avec des chiffres clés"),
		];

	}

	/**
	 * Le surtitre et le titre d'un écran du diagnostic, à la forme des étapes de la page publique.
	 */
	protected static function getHead(string $title, string $note = ''): string {

		$h = '<div class="util-stack util-stack-xs">';
			$h .= '<div class="util-scope-line-title util-scope-line-title-sm">'.s("Diagnostic de positionnement").'</div>';
			$h .= '<h2 class="mb-0">'.$title.'</h2>';
		$h .= '</div>';
		$h .= $note;

		return $h;

	}

	/**
	 * L'accueil : ce que le diagnostic recommande, sa durée, ce que devient le résultat, puis
	 * « Commencer ». Un visiteur lit à la place de « Commencer » la carte qui le connecte : le diagnostic
	 * se fait connecté, sans quoi rien ne le rattacherait à l'inscription qui suit (décidé le 2026-12-13).
	 */
	public function getHome(\Collection $cCourse, bool $online, string $urlStep): string {

		$name = encode($this->eStructureCommunity['name']);

		$h = '<section class="onboarding-step is-current"><div>';

			$h .= self::getHead(s("Quel parcours pour piloter votre exploitation ?"));

			$h .= '<p class="mt-2 mb-0">'.s("Ce diagnostic vous recommande l’une des deux formations de {network}, « {course1} » ou « {course2} ».", [
				'network' => $name,
				'course1' => encode($cCourse[1]['name']),
				'course2' => encode($cCourse[2]['name']),
			]).'</p>';

			$h .= '<div class="mt-2">'.CourseUi::getFicheRecord(
				\main\DesignUi::getRecordItem(s("Durée"), s("Environ 5 minutes")).
				\main\DesignUi::getRecordItem(s("Questions"), s("9 à 11, selon vos réponses")).
				\main\DesignUi::getRecordItem(s("Résultat"), s("Gardé dans votre compte, il part à {network} avec votre inscription", ['network' => $name]))
			).'</div>';

			$h .= '<p class="mt-2 mb-0">'.s("Ce diagnostic part de ce que vous savez déjà faire. Il ne s’agit pas d’un examen. « Pas encore » et « Je ne sais pas » sont des réponses utiles : elles nous évitent de vous orienter vers un parcours qui ne vous conviendrait pas.").'</p>';

			if($online === FALSE) {
				$h .= '<div class="mt-2">'.$this->getAccountCard().'</div>';
			}

		$h .= '</div></section>';

		if($online) {
			$h .= '<div class="onboarding-footer"><div class="onboarding-footer-main"><a href="'.$urlStep.'" class="btn btn-primary btn-lg">'.s("Commencer").'</a></div></div>';
		}

		return $this->getPanel($h);

	}

	/**
	 * La carte du visiteur, celle de la fiche d'une date (`DatePublicUi::getAccountNotice()`), avec les
	 * deux gestes de la page de connexion. Les deux reviennent à l'accueil du diagnostic.
	 */
	protected function getAccountCard(): string {

		$redirect = urlencode(self::url($this->eCommunity));

		$h = '<p>'.s("Connectez-vous pour faire le diagnostic. Votre compte garde le résultat, et votre inscription à une date l’emporte à {network}.", ['network' => encode($this->eStructureCommunity['name'])]).'</p>';
		$h .= '<div class="util-buttons">';
			$h .= '<a href="'.\Lime::getUrl().'/user/log:form?redirect='.$redirect.'" class="btn btn-primary">'.s("Se connecter").'</a> ';
			$h .= '<a href="'.\Lime::getUrl().'/inscription?redirect='.$redirect.'" class="btn btn-outline-primary">'.s("Créer un compte").'</a>';
		$h .= '</div>';

		return \main\DesignUi::getAccentCard('info', NULL, s("{network} propose son diagnostic avec Ouvretaferme", ['network' => encode($this->eStructureCommunity['name'])]), $h, margin: 'mb-0');

	}

	/**
	 * Le cadre d'un écran du diagnostic. Le formulaire d'une étape l'entoure, et non l'inverse : la barre,
	 * la question et le pied restent les enfants directs de `onboarding-steps`, qui les espace.
	 */
	protected function getPanel(string $content, string $formOpen = '', string $formClose = ''): string {

		$h = '<div id="learning-diagnostic" class="onboarding learning-public-steps">';
			$h .= $formOpen;
				$h .= '<div class="util-card onboarding-panel onboarding-panel-plain">';
					$h .= '<div class="onboarding-steps">'.$content.'</div>';
				$h .= '</div>';
			$h .= $formClose;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une étape : la barre et son libellé, le surtitre, la question, ses champs, puis « Retour » et
	 * « Suivant ». Le formulaire porte en champs cachés les réponses des autres étapes, sous `answers`
	 * comme celles de l'étape : chaque envoi les renvoie toutes, et le serveur choisit l'étape suivante
	 * (`DiagnosticLib::getSteps()`), QA et V7 comprises.
	 */
	public function getStep(Diagnostic $eDiagnostic, string $step): string {

		$eDiagnostic->expects(['steps']);

		$answers = $eDiagnostic['answers'];
		$steps = $eDiagnostic['steps'];
		$position = array_search($step, $steps, TRUE);
		$total = count($steps);
		$last = ($position === $total - 1);

		$question = self::getQuestion($step);

		$form = new \util\FormUi(['columns' => 1]);

		$formOpen = $form->openAjax(self::url($this->eCommunity).'/:doStep', ['id' => 'learning-diagnostic-form']);
		$formOpen .= $form->hidden('step', $step);
		$formOpen .= $form->hidden('direction', 'next');
		$formOpen .= $this->getAnswersHidden($form, $step, $answers);

			$h = '';

			$h .= '<div class="onboarding-progress">';
				$h .= '<div class="onboarding-stepper">';
					for($index = 0; $index < $total; $index++) {
						$h .= '<span'.($index < $position ? ' class="is-done"' : ($index === $position ? ' class="is-current"' : '')).'></span>';
					}
				$h .= '</div>';
				$h .= '<div class="onboarding-progress-label">'.s("Étape {position} sur {total}, {remaining}", [
					'position' => $position + 1,
					'total' => $total,
					'remaining' => self::getRemaining($total - $position),
				]).'</div>';
			$h .= '</div>';

			$h .= '<section class="onboarding-step is-current"><div>';

				$h .= '<div class="util-stack util-stack-xs">';
					$h .= '<div class="util-scope-line-title util-scope-line-title-sm">'.$question['block'].'</div>';
					$h .= '<h2 class="mb-0">'.$question['title'].'</h2>';
				$h .= '</div>';

				if(isset($question['hint'])) {
					$h .= '<p class="util-annotation mt-1 mb-0">'.$question['hint'].'</p>';
				}

				$h .= '<div class="mt-2" data-wrapper="answers">'.$this->getFields($form, $step, $answers).'</div>';

			$h .= '</div></section>';

			$h .= '<div class="onboarding-footer">';
				$h .= '<div class="onboarding-footer-side">';
					if($position === 0) {
						$h .= '<a href="'.self::url($this->eCommunity).'" class="btn btn-outline-primary">'.s("Retour").'</a>';
					} else {
						$h .= $form->button(s("Retour"), ['class' => 'btn btn-outline-primary', 'onclick' => 'LearningDiagnostic.back(this)']);
					}
				$h .= '</div>';
				$h .= '<div class="onboarding-footer-main">'.$form->submit($last ? s("Voir ma proposition") : s("Suivant"), ['class' => 'btn btn-primary']).'</div>';
			$h .= '</div>';

		return $this->getPanel($h, $formOpen, $form->close());

	}

	/**
	 * Les réponses déjà données aux autres étapes, une valeur par champ caché, sous les noms que leurs
	 * étapes postent. Celles de l'étape affichée viennent de ses champs : une case décochée doit pouvoir
	 * effacer sa réponse.
	 */
	protected function getAnswersHidden(\util\FormUi $form, string $step, array $answers): string {

		$keys = match($step) {
			'Q1' => array_keys(self::getSituation()),
			'Q4', 'Q5' => [$step, $step.'other'],
			default => [$step]
		};

		$h = '';

		foreach($answers as $key => $value) {

			if(
				in_array($key, $keys, TRUE) or
				$value === NULL
			) {
				continue;
			}

			if(is_array($value)) {
				foreach($value as $index => $item) {
					if($item !== NULL) {
						$h .= $form->hidden('answers['.$key.']'.(in_array($key, ['Q4', 'Q5'], TRUE) ? '[]' : '['.$index.']'), $item);
					}
				}
			} else {
				$h .= $form->hidden('answers['.$key.']', $value);
			}

		}

		return $h;

	}

	/**
	 * Le temps qui reste, à leur cadence : 27 secondes par étape, arrondies à la minute.
	 */
	protected static function getRemaining(int $steps): string {

		$minutes = (int)floor($steps * 0.45 + 0.5);

		return ($minutes < 1)
			? s("moins d’une minute")
			: p("environ {value} minute restante", "environ {value} minutes restantes", $minutes);

	}

	protected function getFields(\util\FormUi $form, string $step, array $answers): string {

		$question = self::getQuestion($step);
		$encode = fn(array $labels): array => array_map(encode(...), $labels);

		switch($step) {

			case 'Q1' :
				$h = '';
				foreach(self::getSituation() as $key => [$label, $options]) {
					$h .= $form->group($label, $form->select('answers['.$key.']', $options, $answers[$key] ?? NULL));
				}
				return $h;

			case 'Q7' :
			case 'QA' :
				$h = CourseUi::getFicheRecord(
					\main\DesignUi::getRecordItem(s("Pas encore"), s("Je ne sais pas faire ou je ne connais pas.")).
					\main\DesignUi::getRecordItem(s("Avec de l’aide"), s("Je sais faire si on m’accompagne.")).
					\main\DesignUi::getRecordItem(s("Seul·e"), s("Je sais faire et j’en comprends le résultat.")),
					'mb-2'
				);
				$h .= '<div class="form-control-block">';
					foreach($question['rows'] as $row => $label) {
						$h .= $form->group('<b>'.$label.'</b>', $form->radios('answers['.$step.']['.$row.']', self::getLevels(), $answers[$step][$row] ?? NULL, ['required' => TRUE, 'columns' => 3]), nested: TRUE);
					}
				$h .= '</div>';
				return $h;

			case 'Q4' :
			case 'Q5' :
				$other = ($step === 'Q4') ? Diagnostic::Q4_OTHER : Diagnostic::Q5_OTHER;
				$h = '<div data-wrapper="answers['.$step.']">'.$form->checkboxes('answers['.$step.'][]', $encode($question['options']), $answers[$step] ?? [], ['all' => FALSE, 'columns' => 1]).'</div>';
				$h .= $form->text('answers['.$step.'other]', $answers[$step.'other'] ?? NULL, [
					'class' => 'mt-1'.(in_array($other, $answers[$step] ?? [], TRUE) ? '' : ' hide'),
					'placeholder' => s("À préciser"),
					'data-diagnostic-other' => $step,
				]);
				return $h;

			case 'TB2' :
				$h = self::getSpreadsheetTable();
				$options = array_map(fn(string $label): string => str_starts_with($label, '=') ? '<samp>'.encode($label).'</samp>' : encode($label), $question['options']);
				$h .= '<div data-wrapper="answers['.$step.']">'.$form->radios('answers['.$step.']', $options, $answers[$step] ?? NULL, ['required' => TRUE, 'columns' => 1]).'</div>';
				return $h;

			default :
				return '<div data-wrapper="answers['.$step.']">'.$form->radios('answers['.$step.']', $encode($question['options']), $answers[$step] ?? NULL, ['required' => TRUE, 'columns' => 1]).'</div>';

		}

	}

	/**
	 * Le tableau de la mise en situation : la lettre de chaque colonne au-dessus de son libellé et le
	 * numéro de la ligne devant elle, pour que B2, C2 et D2 se lisent, la cellule à trouver en évidence.
	 */
	protected static function getSpreadsheetTable(): string {

		$column = fn(string $letter, string $label, string $class = ''): string => '<th'.($class === '' ? '' : ' class="'.$class.'"').'><div class="util-annotation">'.$letter.'</div>'.$label.'</th>';

		$h = '<table class="mb-2">';
			$h .= '<thead><tr>';
				$h .= '<th class="td-min-content"></th>';
				$h .= $column('A', s("Mois"));
				$h .= $column('B', s("Solde de début"), 'text-end');
				$h .= $column('C', s("Encaisse&shy;ments"), 'text-end');
				$h .= $column('D', s("Décaisse&shy;ments"), 'text-end');
				$h .= $column('E', s("Solde de fin"), 'text-end');
			$h .= '</tr></thead>';
			$h .= '<tbody><tr>';
				$h .= '<td class="td-min-content"><span class="util-annotation">2</span></td>';
				$h .= '<td>'.s("Janvier").'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::number(2000).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::number(1500).'</td>';
				$h .= '<td class="text-end">'.\util\TextUi::number(2500).'</td>';
				$h .= '<td class="text-end t-highlight"><b>'.s("E2 ?").'</b></td>';
			$h .= '</tr></tbody>';
		$h .= '</table>';

		return $h;

	}

	/**
	 * Le résultat : le verdict en titre, deux phrases au plus, le profil replié sous « Voir mon profil
	 * détaillé » (décidé le 2026-12-13), « Modifier mes réponses », et à droite la formation recommandée
	 * avec ses dates. La demande d'échange ne se propose que sur un résultat à discuter.
	 */
	public function getResult(Diagnostic $eDiagnostic, Course $eCourse, \Collection $cDate): string {

		$eDiagnostic->expects(['computed']);

		$computed = $eDiagnostic['computed'];

		$network = encode($this->eStructureCommunity['name']);

		[$title, $texts] = match($eDiagnostic['result']) {
			Diagnostic::LEVEL_1 => [
				s("Nous vous proposons de suivre le niveau 1"),
				[s("Ce parcours vous permettra de poser des repères solides : mieux comprendre vos résultats comptables, analyser votre trésorerie et construire vos premiers outils de pilotage économique.")]
			],
			Diagnostic::LEVEL_2 => [
				s("Nous vous recommandons le niveau 2"),
				array_merge(
					[s("Vos connaissances et votre expérience vous permettent d’envisager un travail plus approfondi sur l’analyse financière, la rentabilité de vos ateliers, les simulations économiques et l’évaluation de vos décisions d’investissement.")],
					$computed['beyond'] ? [s("Vous maîtrisez déjà l’essentiel des notions de ce niveau : des approfondissements pourront vous être proposés pour aller plus loin.")] : []
				)
			],
			Diagnostic::CONCERTATION => [
				s("Votre orientation sera décidée avec vous"),
				[
					s("Vos réponses montrent de bonnes bases, et plusieurs sujets du niveau 2 sont encore nouveaux pour vous. Nous vous conseillons de suivre le niveau 1, pour consolider ces points et gagner en aisance."),
					s("Si vous souhaitez candidater au niveau 2, c’est envisageable : {network} en décide avec vous lors d’un échange.", ['network' => $network]),
				]
			],
			Diagnostic::CALL => [
				s("Nous vous proposons le niveau 2, après un court échange"),
				[s("Vos réponses montrent de solides acquis. Un court échange téléphonique confirmera avec vous que ce niveau vous convient. Vous pouvez vous inscrire dès maintenant : {network} vous appellera avant de valider.", ['network' => $network])]
			],
		};

		$content = '<div class="util-card onboarding-panel onboarding-panel-plain onboarding-panel-merge-md-down"><div class="onboarding-steps">';

			$content .= '<div>';
				$content .= self::getHead($title);
				foreach($texts as $text) {
					$content .= '<p class="mt-1 mb-0">'.$text.'</p>';
				}
			$content .= '</div>';

			$content .= '<section class="onboarding-step is-current"><div>';
				$content .= '<h3 class="mb-0">'.s("Votre profil").'</h3>';
				$content .= \main\DesignUi::getFold(\main\DesignUi::getFoldHead(s("Voir mon profil détaillé")), self::getProfile($eDiagnostic));
				if($computed['advanced'] === FALSE) {
					$content .= '<p class="util-annotation mt-1 mb-0">'.s("Vos réponses aux bases suffisent à vous orienter : le diagnostic ne vous a pas posé les questions du niveau 2 (emprunts, investissements, coûts complets, hypothèses).").'</p>';
				}
			$content .= '</div></section>';

			$content .= '<div class="onboarding-footer"><div class="onboarding-footer-side">';
				$content .= '<a href="'.self::url($this->eCommunity).'?step=Q1" class="btn btn-outline-primary">'.s("Modifier mes réponses").'</a>';
			$content .= '</div></div>';

		$content .= '</div></div>';

		return \main\DesignUi::getLayoutAside($content, $this->getResultSide($eDiagnostic, $eCourse, $cDate), 'md', contentAttributes: ['class' => 'onboarding learning-public-steps']);

	}

	/**
	 * La formation recommandée, ses dates à venir et le geste vers elles, comme le résumé d'une date ;
	 * dessous, la demande d'échange d'un résultat à discuter, ou ce qu'elle est devenue.
	 */
	public function getResultSide(Diagnostic $eDiagnostic, Course $eCourse, \Collection $cDate): string {

		$level = $eDiagnostic->getLevel();

		$h = '<div id="learning-diagnostic-side" class="util-block">';

			$h .= \main\DesignUi::getBasketHead(encode($eCourse['name']), \Asset::icon('signpost-split'));

			if($cDate->empty()) {
				$h .= \main\DesignUi::getBasketRow(s("Aucune date à venir pour le moment"), annotation: TRUE);
			} else {
				foreach($cDate as $eDate) {
					$h .= \main\DesignUi::getBasketRow(DateUi::getDays($eDate).'<div class="util-annotation">'.DateUi::getLine($eDate).'</div>', icon: \Asset::icon('calendar-event'));
				}
				$h .= '<div class="mt-1"><a href="'.DatePublicUi::urlDate($this->eCommunity, $cDate->first()).'" class="btn btn-primary btn-lg">'.s("Voir les dates du niveau {value}", $level).'</a></div>';
			}

			if($eDiagnostic->acceptCall()) {
				$h .= '<div class="mt-1"><a href="'.self::urlCall($this->eCommunity).'" class="btn btn-outline-primary btn-lg">'.\Asset::icon('telephone').' '.s("Demander un échange").'</a></div>';
			} else if($eDiagnostic->hasCall()) {
				$h .= \main\DesignUi::getCallout('success', '<p class="mb-0">'.s("{network} vous rappelle au {phone}, {slot}, et a reçu votre diagnostic.", [
					'network' => encode($this->eStructureCommunity['name']),
					'phone' => encode($eDiagnostic['callPhone']),
					'slot' => self::getSlotPhrase($eDiagnostic['callSlot']),
				]).'</p>', 'mt-1');
			}

		$h .= '</div>';

		return $h;

	}

	public static function getSlotPhrase(string $slot): string {

		return match($slot) {
			Diagnostic::ANY => s("au créneau qui lui convient"),
			Diagnostic::MORNING => s("le matin"),
			Diagnostic::AFTERNOON => s("l’après-midi"),
			Diagnostic::EVENING => s("le soir"),
		};

	}

	/**
	 * Le profil par domaine : les bases du niveau 1, puis les notions du niveau 2 quand leurs questions
	 * ont été posées. L'état seul, la barre en donnant la part.
	 */
	public static function getProfile(Diagnostic $eDiagnostic): string {

		$profile = $eDiagnostic->getProfile();
		$domains = self::getDomains();

		$rows = function(array $codes) use($profile, $domains): string {

			$h = '';

			foreach($codes as $code) {

				if(array_key_exists($code, $profile) === FALSE) {
					continue;
				}

				$percent = $profile[$code];

				[$color, $badge] = match(Diagnostic::getStatus($code, $percent)) {
					'acquired' => ['success', 'badge-success'],
					'building' => ['info', 'badge-info badge-outline'],
					'discover' => ['muted', 'badge-neutral badge-outline'],
				};

				$h .= \main\DesignUi::getShareRow(encode($domains[$code]), '<span class="badge '.$badge.'">'.self::getStatusLabel($code, $percent).'</span>', parts: [[max(4, $percent), $color]]);

			}

			return $h;

		};

		$h = '<h4 class="mt-2">'.s("Les bases du niveau 1").'</h4>';
		$h .= \main\DesignUi::getShare($rows(Diagnostic::BASIC), inline: TRUE);

		if($eDiagnostic['computed']['advanced']) {
			$h .= '<h4 class="mt-2">'.s("Les notions du niveau 2").'</h4>';
			$h .= \main\DesignUi::getShare($rows(Diagnostic::ADVANCED), inline: TRUE);
		}

		return $h;

	}

	public static function getStatusLabel(string $domain, int $percent): string {

		return match(Diagnostic::getStatus($domain, $percent)) {
			'acquired' => s("Acquis"),
			'building' => s("En construction"),
			'discover' => s("À découvrir"),
		};

	}

	/**
	 * La demande d'échange : le compte donne l'identité, la personne le téléphone, le créneau et ce
	 * qu'elle veut signaler.
	 */
	public function getCall(Diagnostic $eDiagnostic, \user\User $eUser): \Panel {

		$form = new \util\FormUi();

		$h = $form->openAjax(self::urlCall($this->eCommunity).'/:doCall', ['id' => 'learning-diagnostic-call']);

			$h .= '<p>'.s("Vous demandez un échange avec votre compte, {name}, {email}.", ['name' => \user\UserUi::name($eUser), 'email' => encode($eUser['email'])]).'</p>';

			$h .= $form->group(s("Téléphone"), $form->text('callPhone', $eDiagnostic['callPhone'] ?? $eUser['phone']), ['data-wrapper' => 'callPhone']);
			$h .= $form->group(s("Créneau souhaité"), $form->radios('callSlot', self::p('callSlot')->values, $eDiagnostic['callSlot'], ['required' => TRUE, 'columns' => 4]), ['data-wrapper' => 'callSlot']);
			$h .= $form->group(s("Un élément à signaler sur votre situation, vos attentes ou vos projets"), $form->textarea('callNote', $eDiagnostic['callNote']), ['data-wrapper' => 'callNote']);

			$h .= \main\DesignUi::getCallout('info', '<p class="mb-0">'.s("{network} reçoit votre demande avec votre diagnostic, et ne l’utilise que pour vous orienter et vous rappeler.", ['network' => encode($this->eStructureCommunity['name'])]).'</p>');

			$h .= $form->group(content: $form->submit(s("Envoyer ma demande")));

		$h .= $form->close();

		return new \Panel(
			id: 'panel-learning-diagnostic-call',
			title: s("Demander un échange"),
			subTitle: s("{network} · 15 minutes, sans engagement", ['network' => encode($this->eStructureCommunity['name'])]),
			body: $h
		);

	}

	/**
	 * L'affiche de la liste des formations du réseau, au-dessus des formations (décidé le 2026-12-14) :
	 * l'invitation au diagnostic, ou ce que le dernier diagnostic du compte lui recommande.
	 */
	public static function getListCard(\structure\Community $eCommunity, Diagnostic $eDiagnostic, string $blank): string {

		if($eDiagnostic->empty()) {

			return \main\DesignUi::getStartPoster(
				title: s("Analyser sa comptabilité et piloter la performance économique et financière de son exploitation agricole"),
				word: [s("Analyser"), s("piloter")],
				content: '<p><b>'.s("Quel parcours correspond le mieux à vos besoins de pilotage économique et financier ?").'<br/>'.s("Niveau 1 ou niveau 2 ?").'</b></p>'.
					'<p>'.s("Répondez en 5 minutes à quelques questions afin de nous aider à vous orienter vers le parcours le plus adapté à vos connaissances et aux décisions que vous souhaitez préparer pour votre exploitation.").'</p>'.
					'<p>'.s("Les deux parcours sont complémentaires, et vous pouvez suivre l'un sans l'autre.").'</p>',
				buttons: '<a href="'.self::url($eCommunity).'" class="btn btn-primary btn-lg"'.$blank.'>'.s("Faire le diagnostic").'</a>',
				friend: 'panneau',
				companion: 'abeille'
			);

		}

		$level = match($eDiagnostic['result']) {
			Diagnostic::LEVEL_1, Diagnostic::CONCERTATION => s("niveau 1"),
			Diagnostic::LEVEL_2, Diagnostic::CALL => s("niveau 2")
		};

		$buttons = '<a href="'.self::urlResult($eCommunity).'" class="btn btn-primary btn-lg"'.$blank.'>'.s("Voir mon résultat").'</a>';
		$buttons .= ' <a href="'.self::url($eCommunity).'?step=Q1" class="btn btn-outline-primary btn-lg"'.$blank.'>'.s("Refaire le diagnostic").'</a>';

		return \main\DesignUi::getStartPoster(
			title: s("Votre diagnostic vous recommande le {value}", $level),
			word: $level,
			content: '<p>'.s("Vous avez fait le diagnostic de positionnement le {date}. Retrouvez votre résultat et les dates de la formation qu'il vous recommande.", ['date' => \util\DateUi::textual($eDiagnostic['createdAt'], \util\DateUi::DATE)]).'</p>',
			buttons: $buttons,
			friend: 'panneau',
			companion: 'abeille'
		);

	}

	/**
	 * La ligne du résumé d'une date d'une formation du diagnostic, juste avant le geste qui inscrit :
	 * le lien vers le diagnostic, ou ce que le dernier diagnostic du compte recommande.
	 */
	public static function getDateRow(\structure\Community $eCommunity, Date $eDate, Diagnostic $eDiagnostic, \Collection $cCourseDiagnostic, string $blank): string {

		if($eDiagnostic->empty()) {
			return \main\DesignUi::getBasketRow('<a href="'.self::url($eCommunity).'"'.$blank.'>'.s("Faire le diagnostic de positionnement").'</a><br/><span class="color-muted">'.s("Niveau 1 ou niveau 2, en 5 minutes").'</span>', icon: \Asset::icon('signpost-split'));
		}

		$level = $eDiagnostic->getLevel();
		$day = \util\DateUi::textual($eDiagnostic['createdAt'], \util\DateUi::DAY_MONTH);

		if(Diagnostic::getCourseLevel($eDate['course']) === $level) {
			return \main\DesignUi::getBasketRow(
				s("Votre diagnostic du {date} vous recommande ce niveau", ['date' => $day]).'<br/><span class="color-muted">'.s("Il sera transmis à {network} avec votre inscription", ['network' => encode($eDate['course']['community']['name'])]).'</span>',
				icon: \Asset::icon('check-lg'),
				iconAttributes: ['class' => 'color-success']
			);
		}

		$h = s("Votre diagnostic du {date} vous recommande le niveau {value}", ['date' => $day, 'value' => $level]);

		if($cCourseDiagnostic->offsetExists($level)) {
			$h .= '<br/><a href="'.self::urlResult($eCommunity).'"'.$blank.'>'.s("Voir les dates du niveau {value}", $level).'</a>';
		}

		return \main\DesignUi::getBasketRow($h, icon: \Asset::icon('signpost-split'));

	}

	/**
	 * La pastille de la colonne « Diagnostic » de la liste des inscrits : le résultat, en orange quand il
	 * ne recommande pas le niveau de la date.
	 */
	public static function getBadge(Diagnostic $eDiagnostic, Date $eDate): string {

		$match = (Diagnostic::getCourseLevel($eDate['course']) === $eDiagnostic->getLevel());

		$label = match($eDiagnostic['result']) {
			Diagnostic::LEVEL_1 => s("Niveau 1"),
			Diagnostic::LEVEL_2 => s("Niveau 2"),
			Diagnostic::CONCERTATION, Diagnostic::CALL => s("À discuter"),
		};

		if($eDiagnostic->isToDiscuss()) {
			$class = 'badge-warning';
		} else {
			$class = $match ? 'badge-success badge-outline' : 'badge-warning badge-outline';
		}

		return '<span class="badge '.$class.'">'.$label.'</span><span class="util-table-stack-card-only"> '.s("au diagnostic").'</span>';

	}

	/**
	 * Le résultat en fiche, pour le réseau : le jour, le verdict, le score de prérequis, l'aisance avec
	 * le tableur, et l'échange demandé.
	 */
	public static function getRecord(Diagnostic $eDiagnostic): string {

		$computed = $eDiagnostic['computed'];

		$verdict = match($eDiagnostic['result']) {
			Diagnostic::LEVEL_1 => '<span class="badge badge-success">'.s("Niveau 1").'</span>',
			Diagnostic::LEVEL_2 => '<span class="badge badge-success">'.s("Niveau 2").'</span>',
			Diagnostic::CONCERTATION => '<span class="badge badge-warning">'.s("À discuter").'</span> <span class="util-annotation">'.s("niveau 1 conseillé en priorité, niveau 2 envisageable").'</span>',
			Diagnostic::CALL => '<span class="badge badge-warning">'.s("À discuter").'</span> <span class="util-annotation">'.s("niveau 2 après un échange téléphonique").'</span>',
		};

		$h = \main\DesignUi::getRecordItem(s("Fait le"), \util\DateUi::textual($eDiagnostic['createdAt'], \util\DateUi::DATE));
		$h .= \main\DesignUi::getRecordItem(s("Résultat"), $verdict);
		$h .= \main\DesignUi::getRecordItem(s("Prérequis du niveau 2"), s("{value} %", $eDiagnostic['prerequisite']));

		if($computed['spreadsheet'] !== NULL) {
			$h .= \main\DesignUi::getRecordItem(s("Aisance avec le tableur"), self::getSpreadsheetLabel($computed['spreadsheet']['level']));
		}

		if($eDiagnostic->hasCall()) {
			$h .= \main\DesignUi::getRecordItem(s("Échange"), s("Demandé le {date}, {slot}, au {phone}", [
				'date' => \util\DateUi::textual($eDiagnostic['callAt'], \util\DateUi::DAY_MONTH),
				'slot' => self::getSlotPhrase($eDiagnostic['callSlot']),
				'phone' => encode($eDiagnostic['callPhone']),
			]));
			if($eDiagnostic['callNote'] !== NULL) {
				$h .= \main\DesignUi::getRecordItem(s("Signalé à l’échange"), \util\TextUi::multiline(encode($eDiagnostic['callNote'])), class: 'util-record-item-wide');
			}
		}

		return CourseUi::getFicheRecord($h);

	}

	public static function getSpreadsheetLabel(string $level): string {

		return match($level) {
			'confirmed' => s("Confirmée"),
			'fragile' => s("Fragile"),
			'check' => s("À vérifier"),
		};

	}

	/**
	 * Les points clés qui justifient le résultat, une ligne cochée par point (`DiagnosticLib::fill()`).
	 */
	public static function getKeyPoints(array $points, array $answers): string {

		$icons = [
			'ok' => ['check-circle', 'color-success'],
			'alert' => ['exclamation-triangle', 'color-warning'],
			'blocking' => ['x-circle', 'color-danger'],
			'info' => ['info-circle', 'color-muted'],
		];

		$h = '<div class="util-stack util-stack-xs">';

			foreach($points as $point) {
				[$icon, $color] = $icons[$point['state']];
				$h .= '<div class="util-tick-line"><span class="'.$color.'">'.\Asset::icon($icon).'</span><div>'.self::getKeyPoint($point, $answers).'</div></div>';
			}

		$h .= '</div>';

		return $h;

	}

	/**
	 * Un point clé en phrase : leur grille écrivait « Sujet : ce qui lui arrive », que le produit n'écrit
	 * pas.
	 */
	protected static function getKeyPoint(array $point, array $answers): string {

		$domains = self::getDomains();
		$values = $point['values'];

		$domainList = fn(array $percents): string => implode(', ', array_map(
			fn(string $domain, int $percent): string => mb_strtolower(mb_substr($domains[$domain], 0, 1)).mb_substr($domains[$domain], 1).' ('.s("{value} %", $percent).')',
			array_keys($percents),
			$percents
		));

		$domainNames = fn(array $codes): string => implode(', ', array_map(fn(string $domain): string => mb_strtolower(mb_substr($domains[$domain], 0, 1)).mb_substr($domains[$domain], 1), $codes));

		return match($point['code']) {
			'concertation' => s("Les bases du niveau 1 sont acquises, mais {count} domaines du niveau 2 sur 4 restent à découvrir ({domains}).", ['count' => count($values['domains']), 'domains' => $domainNames($values['domains'])]),
			'callTopics' => self::getCallTopics($values, $answers),
			'basicAcquired' => s("Les trois domaines des bases du niveau 1 sont acquis, {domains}.", ['domains' => $domainList($values['domains'])]),
			'basicMissing' => s("Les bases du niveau 1 ne sont pas acquises en {domains}, donc le niveau 2 n’est pas proposé.", ['domains' => $domainList($values['domains'])]),
			'prerequisite' => s("Le score de prérequis du niveau 2 est de {score} % (connaissances {knowledge} %, savoir-faire déclarés {skills} %, pratiques {practices} %), pour un échange à partir de {call} % et un niveau 2 direct à partir de {advanced} %.", $values + ['call' => Diagnostic::THRESHOLD_CALL, 'advanced' => Diagnostic::THRESHOLD_ADVANCED]),
			'cashDistinguished' => s("La personne distingue clairement le résultat comptable de la trésorerie."),
			'cashPartial' => s("La personne explique l’écart entre le résultat et la trésorerie par les seuls emprunts, une notion à approfondir en séance."),
			'cashMissing' => s("La personne ne distingue pas encore le résultat comptable de la trésorerie, un point clé des bases à travailler."),
			'priceAnticipated' => s("La personne anticipe l’effet d’une baisse de prix de 10 % sur le résultat, ce qui ajoute {value} points.", $values['bonus']),
			'priceUnderestimated' => s("La personne sous-estime l’effet d’une baisse de prix de 10 % sur le résultat, et les simulations du niveau 2 sont à travailler."),
			'mastery' => $values['beyond']
				? s("La personne maîtrise déjà {value} % des notions d’approfondissement du niveau 2, et des approfondissements peuvent lui être proposés.", $values['mastery'])
				: s("La personne maîtrise déjà {value} % des notions d’approfondissement du niveau 2.", $values['mastery']),
			'spreadsheetConfirmed' => s("L’aisance avec le tableur est confirmée, la personne dit utiliser des formules et trouve la formule du solde de trésorerie."),
			'spreadsheetFragile' => $values['call']
				? s("L’aisance avec le tableur est fragile, la personne dit peu l’utiliser et ne trouve pas la formule du solde. Prévoir un accompagnement sur les exercices sur tableur (plan de trésorerie au niveau 1, simulation d’investissement au niveau 2), et l’échange téléphonique le vérifiera.")
				: s("L’aisance avec le tableur est fragile, la personne dit peu l’utiliser et ne trouve pas la formule du solde. Prévoir un accompagnement sur les exercices sur tableur (plan de trésorerie au niveau 1, simulation d’investissement au niveau 2)."),
			'spreadsheetCheck' => $values['ok']
				? s("L’aisance avec le tableur est à vérifier, la personne trouve la formule du solde alors qu’elle dit peu utiliser le tableur.")
				: s("L’aisance avec le tableur est à vérifier, la personne dit utiliser des formules mais ne trouve pas la formule du solde de trésorerie."),
			'callToSchedule' => s("Un échange téléphonique reste à programmer avec la personne avant de confirmer le niveau 2."),
			'underestimate' => s("Les connaissances vérifiées dépassent nettement l’auto-évaluation, la personne sous-estime peut-être son niveau."),
			'overestimate' => s("L’auto-évaluation dépasse nettement les connaissances vérifiées, la personne surestime peut-être son niveau."),
			'dontKnow' => s("La personne a répondu « Je ne sais pas » à {dontKnow} mises en situation sur {questions}.", $values),
			'needsBasic' => s("Les préoccupations que la personne veut traiter relèvent des bases du niveau 1."),
			'needsAdvanced' => s("Les préoccupations que la personne veut traiter relèvent de l’approfondissement du niveau 2."),
			'callRequested' => s("La personne a demandé un échange téléphonique, {slot}.", ['slot' => self::getSlotPhrase($values['slot'])]),
			'callNone' => s("La personne n’a pas demandé d’échange."),
		};

	}

	protected static function getCallTopics(array $values, array $answers): string {

		$needs = self::getOptionLabels('Q5', $values['needs'], $answers['Q5other'] ?? NULL);
		$documents = self::getQuestion('Q3')['options'][$values['documents']];

		$h = s("Pour l’échange, la personne veut traiter en priorité ces sujets : {needs}.", ['needs' => mb_strtolower(mb_substr($needs, 0, 1)).mb_substr($needs, 1)]);

		if($values['spreadsheet'] !== NULL) {
			$h .= ' '.s("Son aisance avec le tableur est {value}.", mb_strtolower(self::getSpreadsheetLabel($values['spreadsheet'])));
		}

		$h .= ' '.s("Elle dit de ses documents comptables « {value} ». Le rythme possible sur 14 heures reste à évaluer avec elle.", encode($documents));

		return $h;

	}

	/**
	 * Les options choisies d'une question à choix multiples, « Autre » suivi de ce que la personne a
	 * précisé.
	 */
	protected static function getOptionLabels(string $step, array $options, ?string $other): string {

		$labels = self::getQuestion($step)['options'];
		$otherOption = ($step === 'Q4') ? Diagnostic::Q4_OTHER : Diagnostic::Q5_OTHER;

		return implode(' ; ', array_map(
			fn(int $option): string => ($option === $otherOption and $other !== NULL) ? encode($labels[$option].' ('.$other.')') : encode($labels[$option]),
			$options
		));

	}

	/**
	 * Les réponses que le réseau lit sous le diagnostic, repliées.
	 */
	public static function getAnswers(array $answers): string {

		$situation = [];

		foreach(self::getSituation() as $key => [, $options]) {
			if(($answers[$key] ?? NULL) !== NULL) {
				$situation[] = $options[$answers[$key]];
			}
		}

		$single = fn(string $step): string => (($answers[$step] ?? NULL) === NULL) ? \util\TextUi::none() : encode(self::getQuestion($step)['options'][$answers[$step]]);

		$h = \main\DesignUi::getRecordItem(s("Situation"), encode(implode(', ', $situation)), class: 'util-record-item-wide');
		$h .= \main\DesignUi::getRecordItem(s("Documents comptables"), $single('Q3'), class: 'util-record-item-wide');
		$h .= \main\DesignUi::getRecordItem(s("Suivi de l’exploitation"), self::getOptionLabels('Q4', $answers['Q4'] ?? [], $answers['Q4other'] ?? NULL), class: 'util-record-item-wide');
		$h .= \main\DesignUi::getRecordItem(s("Tableur"), $single('TB'), class: 'util-record-item-wide');

		foreach(['Q7', 'QA'] as $grid) {

			if(($answers[$grid] ?? NULL) === NULL or in_array(NULL, $answers[$grid], TRUE)) {
				continue;
			}

			$levels = self::getLevels();

			foreach(self::getQuestion($grid)['rows'] as $row => $label) {
				$h .= \main\DesignUi::getRecordItem(encode($label), $levels[$answers[$grid][$row]], class: 'util-record-item-wide');
			}

		}

		foreach(['VM', 'V2', 'TB2', 'V7'] as $situationStep) {
			if(($answers[$situationStep] ?? NULL) !== NULL) {
				$h .= \main\DesignUi::getRecordItem(encode(self::getQuestion($situationStep)['title']), $single($situationStep), class: 'util-record-item-wide');
			}
		}

		$h .= \main\DesignUi::getRecordItem(s("Préoccupations"), self::getOptionLabels('Q5', $answers['Q5'] ?? [], $answers['Q5other'] ?? NULL), class: 'util-record-item-wide');

		return \main\DesignUi::getFold(\main\DesignUi::getFoldHead(s("Ses réponses")), CourseUi::getFicheRecord($h));

	}

	/**
	 * La section de la fiche d'une inscription qui porte un diagnostic : le résultat, ce qui le justifie,
	 * le profil, puis les réponses repliées.
	 */
	public static function getEnrollmentSection(Diagnostic $eDiagnostic): string {

		$eDiagnostic->expects(['computed', 'keyPoints']);

		$h = \main\DesignUi::getTitle('h3', s("Diagnostic de positionnement"), class: 'mt-2');
		$h .= self::getRecord($eDiagnostic);
		$h .= '<h4 class="mt-2">'.s("Ce qui justifie le résultat").'</h4>';
		$h .= self::getKeyPoints($eDiagnostic['keyPoints'], $eDiagnostic['answers']);
		$h .= self::getProfile($eDiagnostic);
		$h .= '<div class="mt-2">'.self::getAnswers($eDiagnostic['answers']).'</div>';

		return $h;

	}

	/**
	 * L'e-mail au réseau : à une demande d'échange, ou à une inscription qui porte le diagnostic. Le
	 * résultat s'y écrit en lignes simples, qu'un logiciel de messagerie lit sans la feuille du produit.
	 *
	 * @return array{0: string, 1: string, 2: string}
	 */
	public static function getCommunityMail(Diagnostic $eDiagnostic, DateEnrollment $eDateEnrollment): array {

		$eDiagnostic->expects(['computed', 'keyPoints']);


		$eUser = $eDiagnostic['user'];
		$name = \user\UserUi::name($eUser);
		$day = \util\DateUi::textual($eDiagnostic['createdAt'], \util\DateUi::DAY_MONTH);

		if($eDateEnrollment->empty()) {
			$subject = s("Demande d’échange de {name} après son diagnostic", ['name' => $name]);
			$heroTitle = s("Demande d’échange");
			$heroText = s("{name} a fait le diagnostic de positionnement le {date} et demande un échange, {slot}.", [
				'name' => $name,
				'date' => $day,
				'slot' => self::getSlotPhrase($eDiagnostic['callSlot']),
			]);
		} else {
			$subject = s("Inscription de {name} avec son diagnostic", ['name' => $name]);
			$heroTitle = s("Inscription avec un diagnostic");
			$heroText = s("{name} s’inscrit à « {course} » avec le diagnostic de positionnement fait le {date}.", [
				'name' => $name,
				'course' => encode($eDateEnrollment['date']['course']['name']),
				'date' => $day,
			]);
		}

		$verdict = match($eDiagnostic['result']) {
			Diagnostic::LEVEL_1 => s("Niveau 1"),
			Diagnostic::LEVEL_2 => s("Niveau 2"),
			Diagnostic::CONCERTATION => s("À discuter, niveau 1 conseillé en priorité et niveau 2 envisageable"),
			Diagnostic::CALL => s("À discuter, niveau 2 après un échange téléphonique"),
		};

		$facts = [
			s("Adresse e-mail") => encode($eUser['email']),
		];

		if($eDateEnrollment->notEmpty()) {
			$facts[s("Date")] = DateUi::getDays($eDateEnrollment['date']);
		}

		if($eDiagnostic->hasCall()) {
			$facts[s("Téléphone")] = encode($eDiagnostic['callPhone']);
			if($eDiagnostic['callNote'] !== NULL) {
				$facts[s("Signalé")] = encode($eDiagnostic['callNote']);
			}
		}

		$facts[s("Résultat")] = $verdict;
		$facts[s("Prérequis du niveau 2")] = s("{value} %", $eDiagnostic['prerequisite']);

		foreach($eDiagnostic->getProfile() as $domain => $percent) {
			$facts[encode(self::getDomains()[$domain])] = self::getStatusLabel($domain, $percent).' ('.s("{value} %", $percent).')';
		}

		$content = '<p><b>'.s("Ce qui justifie le résultat").'</b></p>';
		$content .= '<ul>';
			foreach($eDiagnostic['keyPoints'] as $point) {
				$content .= '<li>'.self::getKeyPoint($point, $eDiagnostic['answers']).'</li>';
			}
		$content .= '</ul>';

		return \main\MailSoftwareUi::format(
			$subject,
			$content,
			heroTitle: $heroTitle,
			heroText: $heroText,
			facts: $facts,
			buttonLabel: $eDateEnrollment->empty() ? NULL : s("Voir les inscrits"),
			buttonUrl: $eDateEnrollment->empty() ? NULL : \Lime::getUrl().DateEnrollmentUi::urlList($eDateEnrollment['date'])
		);

	}

	public static function p(string $property): \PropertyDescriber {

		$d = Diagnostic::model()->describer($property, [
			'callPhone' => s("Téléphone"),
			'callSlot' => s("Créneau souhaité"),
			'callNote' => s("Un élément à signaler sur votre situation, vos attentes ou vos projets"),
		]);

		switch($property) {

			case 'callSlot' :
				$d->values = [
					Diagnostic::ANY => s("Peu importe"),
					Diagnostic::MORNING => s("Matin"),
					Diagnostic::AFTERNOON => s("Après-midi"),
					Diagnostic::EVENING => s("Soir"),
				];
				break;

		}

		return $d;

	}

}
?>
