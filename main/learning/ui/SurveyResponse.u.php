<?php
namespace learning;

/**
 * La restitution du questionnaire de satisfaction : les réponses d'une formation, date par date ou
 * toutes ses dates ensemble, et le tableau de tout le réseau. Les réponses ne nomment personne, et
 * celles d'une date ne se montrent qu'à partir de `Date::SURVEY_RESULTS_MIN`.
 */
class SurveyResponseUi {

	// Sur toutes les dates, une réponse libre ne montre que ses plus récentes, jusqu'au lien qui les
	// ouvre toutes.
	const TEXTS_LATEST = 5;

	public function __construct() {
		\Asset::css('learning', 'learning.css');
	}

	public static function url(Course $eCourse, Date $eDate = new Date(), array $query = []): string {

		if($eDate->notEmpty()) {
			$query = ['date' => $eDate['id']] + $query;
		}

		return CourseUi::url($eCourse).'/questionnaire'.($query === [] ? '' : '?'.http_build_query($query));

	}

	public static function urlExport(Course $eCourse, Date $eDate): string {
		return '/learning/survey:export?id='.$eCourse['id'].($eDate->empty() ? '' : '&date='.$eDate['id']);
	}

	public static function urlCommunity(\structure\Structure $eStructure): string {
		return '/groupe/'.$eStructure['id'].'/formations/questionnaire/reponses';
	}

	public static function urlCommunityExport(\structure\Structure $eStructure): string {
		return '/learning/community:exportSurveys?id='.$eStructure['id'];
	}

	/**
	 * La tête de la restitution d'une formation. Qui écrit la formation revient à son éditeur,
	 * l'encadrant à la date qu'il regarde.
	 */
	public function getCourseTitle(Course $eCourse, Date $eDate, bool $withExport): string {

		$eCourse->expects(['canWrite']);

		if($eCourse['canWrite']) {
			$back = CourseUi::urlEdition($eCourse);
			$backLabel = s("Formation");
		} else {
			$back = DateEnrollmentUi::urlList($eDate);
			$backLabel = s("Date");
		}

		return \main\DesignUi::getPageHeader(
			s("Questionnaire de satisfaction"),
			context: encode($eCourse['name']),
			back: $back,
			backLabel: $backLabel,
			tools: $withExport ? $this->getExportButton(self::urlExport($eCourse, $eDate)) : ''
		);

	}

	/**
	 * Le filtre des dates : celle qu'on regarde sur le jeton, et dessous « Toutes les dates » pour qui
	 * les lit toutes (`$all`), puis chaque date dont le questionnaire est parti.
	 */
	public function getDateFilter(Course $eCourse, \Collection $cDate, Date $eDate, bool $all): string {

		if(
			$cDate->count() === 1 and
			$all === FALSE
		) {
			return '';
		}

		$options = [];

		if($all) {
			$options[] = [self::url($eCourse), s("Toutes les dates"), $eDate->empty()];
		}

		foreach($cDate as $eDateItem) {
			$options[] = [self::url($eCourse, $eDateItem), DateUi::getDays($eDateItem), $eDateItem->is($eDate)];
		}

		return \main\DesignUi::getFilter(s("Date"), '<div>'.\main\DesignUi::getChipDropdown($eDate->empty() ? s("Toutes les dates") : DateUi::getDays($eDate), $options, TRUE).'</div>', inline: TRUE);

	}

	/**
	 * Les réponses d'une date (`$eDate`) ou de toutes celles qui en ont assez (`$cDateResults`), une
	 * carte par question. `$texts` est la question dont toutes les réponses libres sont ouvertes.
	 */
	public function getCourse(Course $eCourse, Date $eDate, \Collection $cDateResults, array $figures, array $results, ?int $texts): string {

		$all = $eDate->empty();

		$h = $this->getFigures($figures, $all ? $cDateResults : new \Collection());

		if($all === FALSE and $eDate->hasSurveyResults() === FALSE) {
			$h .= '<div class="util-empty">'.s("Pour garantir l'anonymat des réponses, elles ne sont affichées qu'à partir de {value} répondant·e·s.", Date::SURVEY_RESULTS_MIN).'</div>';
			return $h;
		}

		if($all and $cDateResults->empty()) {
			$h .= '<div class="util-empty">'.s("Aucune date n'a encore les {value} réponses à partir desquelles nous montrons ses réponses.", Date::SURVEY_RESULTS_MIN).'</div>';
			return $h;
		}

		foreach($results['questions'] as $key => $question) {
			$h .= $this->getQuestion($eCourse, $question, $all, ($all and $key !== $texts) ? self::TEXTS_LATEST : NULL, $key);
		}

		return $h;

	}

	/**
	 * Les réponses sur les envois (`SurveyResponseLib::getFigures()`), puis, sur toutes les dates, le
	 * nombre de dates réunies et leur période.
	 */
	protected function getFigures(array $figures, \Collection $cDate): string {

		$items = [$this->getResponsesFigure($figures)];

		if($cDate->notEmpty()) {
			$items[] = \main\DesignUi::getFiguresLineItem((string)$cDate->count(), p("date", "dates", $cDate->count()), more: '<div class="util-annotation">'.$this->getPeriod($cDate).'</div>');
		}

		return \main\DesignUi::getFiguresLine($items, 'mb-2');

	}

	protected function getResponsesFigure(array $figures): string {

		$annotation = ($figures['percent'] === NULL) ? '' : '<div class="util-annotation">'.s("{value} % des personnes", $figures['percent']).'</div>';

		return \main\DesignUi::getFiguresLineItem(s("{value} <small>sur {total}</small>", ['value' => $figures['responses'], 'total' => $figures['mailed']]), p("réponse", "réponses", $figures['responses']), more: $annotation);

	}

	/**
	 * Du premier jour de la plus ancienne date au premier jour de la plus récente, `$cDate` allant de
	 * la plus récente à la plus ancienne.
	 */
	protected function getPeriod(\Collection $cDate): string {

		$first = \util\DateUi::textual($cDate->last()['startAt'], \util\DateUi::DAY_MONTH);
		$last = \util\DateUi::textual($cDate->first()['startAt'], \util\DateUi::DAY_MONTH);

		if($cDate->count() === 1) {
			return s("le {value}", $first);
		}

		return s("du {from} au {to}", ['from' => $first, 'to' => $last]);

	}

	protected function getQuestion(Course $eCourse, array $question, bool $all, ?int $latest, int $key): string {

		$eSurveyQuestion = $question['eSurveyQuestion'];
		$answers = $question['answers'];

		$note = p("{value} réponse", "{value} réponses", $answers);

		if($eSurveyQuestion['type'] === SurveyQuestion::MULTIPLE) {
			$note = p("{value} réponse, plusieurs choix par personne", "{value} réponses, plusieurs choix par personne", $answers);
		}

		$content = match($eSurveyQuestion['type']) {
			SurveyQuestion::SCALE => $this->getScale($question),
			SurveyQuestion::SINGLE, SurveyQuestion::MULTIPLE => $this->getChoices($question, $all),
			SurveyQuestion::TEXT, SurveyQuestion::LONG => $this->getTexts($question['texts'], $all, $latest),
		};

		if(
			in_array($eSurveyQuestion['type'], [SurveyQuestion::TEXT, SurveyQuestion::LONG], TRUE) and
			$latest !== NULL and
			count($question['texts']) > $latest
		) {
			$note = p("{value} réponse, les {latest} dernières", "{value} réponses, les {latest} dernières", $answers, ['latest' => $latest]);
			$note .= ' · <a href="'.self::url($eCourse, query: ['texts' => $key]).'">'.s("Toutes les réponses").'</a>';
		}

		$h = '<div class="util-card mb-2">';
			$h .= \main\DesignUi::getTitle('h3', encode($eSurveyQuestion['label']), '<span class="util-annotation">'.$note.'</span>');
			$h .= ($answers === 0) ? '<p class="util-annotation">'.s("Aucune réponse").'</p>' : $content;
		$h .= '</div>';

		return $h;

	}

	/**
	 * Une échelle : la part des 4 ou 5 en grand, le 5 étant toujours la réponse positive, puis sa
	 * répartition de 1 à 5, les deux bouts nommés.
	 */
	protected function getScale(array $question): string {

		$eSurveyQuestion = $question['eSurveyQuestion'];

		$h = '<div class="mb-2">';
			$h .= '<div class="util-figure-value color-success">'.s("{value} %", $question['positivePercent']).'</div>';
			$h .= '<div class="util-annotation">'.s("{value} sur {total} ont répondu 4 ou 5", ['value' => $question['positive'], 'total' => $question['answers']]).'</div>';
		$h .= '</div>';

		$rows = [];

		foreach($question['rows'] as $row) {

			$label = $row['label'];
			$end = match($label) {
				'1' => $eSurveyQuestion['scaleLow'],
				'5' => $eSurveyQuestion['scaleHigh'],
				default => NULL
			};

			$rows[] = ['label' => $label.($end === NULL ? '' : ' <span class="util-annotation">'.encode($end).'</span>')] + $row;

		}

		return $h.$this->getShare($rows);

	}

	/**
	 * Un choix : une rangée par choix, « Autre » à la fin, puis ce qui a été précisé.
	 */
	protected function getChoices(array $question, bool $all): string {

		$rows = [];

		foreach($question['rows'] as $row) {
			$rows[] = ['label' => encode($row['label'])] + $row;
		}

		if($question['eSurveyQuestion']['other'] or $question['other'] > 0) {
			$rows[] = ['label' => s("Autre"), 'count' => $question['other'], 'percent' => $question['otherPercent']];
		}

		$h = $this->getShare($rows);

		if($question['others'] !== []) {
			$h .= '<p class="util-annotation mt-2 mb-1">'.s("Précisé pour « Autre »").'</p>';
			$h .= $this->getTexts($question['others'], $all, NULL);
		}

		return $h;

	}

	protected function getShare(array $rows): string {

		$h = '';

		foreach($rows as $row) {
			$h .= \main\DesignUi::getShareRow($row['label'], $row['count'].' <span class="util-annotation">'.s("{value} %", $row['percent']).'</span>', parts: [[$row['percent'], 'secondary']]);
		}

		return \main\DesignUi::getShare($h);

	}

	/**
	 * Les réponses écrites, les plus récentes en tête, chacune avec le jour de sa date quand la page
	 * réunit toutes les dates.
	 */
	protected function getTexts(array $texts, bool $all, ?int $latest): string {

		if($latest !== NULL) {
			$texts = array_slice($texts, 0, $latest);
		}

		$rows = '';

		foreach($texts as $text) {

			$cells = '<div>'.\util\TextUi::multiline($text['value']).'</div>';
			if($all) {
				$cells .= '<div class="util-annotation">'.DateUi::getDays($text['eDate'], withYear: FALSE).'</div>';
			}

			$rows .= \main\DesignUi::getRow('div', $cells);

		}

		return \main\DesignUi::getRows($rows);

	}

	/**
	 * L'export d'une formation : une ligne par réponse au questionnaire, sa date, puis une colonne par
	 * question, sous le libellé de la date la plus récente. Rien n'y désigne la personne.
	 */
	public function getExport(array $results): array {

		$questions = $results['questions'];

		$lines = [
			[s("Date"), ...array_map(fn(array $question) => $question['eSurveyQuestion']['label'], array_values($questions))]
		];

		foreach($results['responses'] as $response) {

			$line = [\util\DateUi::numeric($response['eDate']['startAt'], \util\DateUi::DATE)];

			foreach(array_keys($questions) as $key) {

				// Une question facultative laissée vide n'a pas de réponse.
				if(array_key_exists($key, $response['values']) === FALSE) {
					$line[] = '';
					continue;
				}

				$answer = $response['values'][$key];

				if($answer['value'] === SurveyAnswer::OTHER) {
					$line[] = s("Autre, {value}", $answer['other']);
				} else {
					$line[] = str_replace(SurveyAnswer::SEPARATOR, ', ', $answer['value']);
				}

			}

			$lines[] = $line;

		}

		return $lines;

	}

	/**
	 * Le tableau de tout le réseau, lu par sa seule équipe : une ligne par formation, la part des 4 ou
	 * 5 aux deux questions que toutes partagent, la satisfaction et la recommandation.
	 */
	public function getCommunity(array $summary): string {

		$h = \main\DesignUi::getFiguresLine([
			$this->getResponsesFigure($summary['figures']),
			\main\DesignUi::getFiguresLineItem((string)$summary['dates'], p("date", "dates", $summary['dates']), more: '<div class="util-annotation">'.p("sur {value} formation", "sur {value} formations", $summary['courseResults']).'</div>')
		], 'mb-2');

		if($summary['courses'] === []) {
			$h .= '<div class="util-empty">'.s("Aucune formation de ce réseau n'a encore envoyé de questionnaire de satisfaction.").'</div>';
			return $h;
		}

		$h .= '<div class="util-table util-table-hover util-table-stack util-table-stack-line util-list-cards learning-table-surveys">';

			$h .= '<div class="util-table-head">';
				$h .= '<div>'.s("Formation").'</div>';
				$h .= '<div class="text-end">'.s("Satisfaits, 4 ou 5").'</div>';
				$h .= '<div class="text-end">'.s("Réponses").'</div>';
				$h .= '<div class="text-end">'.s("Recommandent, 4 ou 5").'</div>';
			$h .= '</div>';

			foreach($summary['courses'] as $line) {

				$eCourse = $line['eCourse'];

				// Une formation sans envoi n'a pas de réponses à ouvrir.
				$h .= '<div class="util-table-row'.($line['surveyed'] ? ' util-table-row-open' : '').'">';

					$h .= '<div>'.($line['surveyed'] ? '<a href="'.self::url($eCourse).'"><b>'.encode($eCourse['name']).'</b></a>' : encode($eCourse['name'])).'</div>';

					if($line['dates'] === 0) {

						$h .= '<div class="util-table-stack-line-value color-muted">'.($line['surveyed'] ? s("Moins de {value} réponses par date", Date::SURVEY_RESULTS_MIN) : s("Aucun questionnaire envoyé")).'</div>';
						$h .= '<div></div>';
						$h .= '<div></div>';

					} else {

						$h .= $this->getCommunityPercent($line[EnrollmentQuestion::SATISFACTION]['percent'], s("satisfaits"));
						$h .= '<div class="util-table-stack-line-value text-end">'.s("{value} réponses sur {total}", ['value' => $line['responses'], 'total' => $line['mailed']]).'</div>';
						$h .= $this->getCommunityPercent($line[EnrollmentQuestion::RECOMMENDATION]['percent'], s("le recommandent"));

					}

				$h .= '</div>';

			}

		$h .= '</div>';

		return $h;

	}

	protected function getCommunityPercent(?int $percent, string $label): string {

		if($percent === NULL) {
			return '<div class="util-table-stack-line-value text-end">'.\util\TextUi::none().'</div>';
		}

		return '<div class="util-table-stack-line-value text-end color-success">'.s("{value} %", $percent).'<span class="util-table-stack-card-only"> '.$label.'</span></div>';

	}

	public function getCommunityTitle(\structure\Structure $eStructure): string {

		return \main\DesignUi::getPageHeader(
			s("Questionnaires de satisfaction"),
			back: '/groupe/'.$eStructure['id'].'/formations',
			backLabel: s("Formations"),
			tools: $this->getExportButton(self::urlCommunityExport($eStructure))
		);

	}

	/**
	 * L'export du réseau : une ligne par formation, comme le tableau.
	 */
	public function getCommunityExport(array $summary): array {

		$lines = [
			[s("Formation"), s("Dates"), s("Personnes questionnées"), s("Réponses"), s("Satisfaits, 4 ou 5, en %"), s("Recommandent, 4 ou 5, en %")]
		];

		foreach($summary['courses'] as $line) {
			$lines[] = [
				$line['eCourse']['name'],
				$line['dates'],
				$line['mailed'],
				$line['responses'],
				$line[EnrollmentQuestion::SATISFACTION]['percent'] ?? '',
				$line[EnrollmentQuestion::RECOMMENDATION]['percent'] ?? ''
			];
		}

		return $lines;

	}

	protected function getExportButton(string $url): string {
		return '<a href="'.$url.'" class="btn btn-outline-primary" data-ajax-download data-waiter>'.\Asset::icon('download').' '.s("Exporter en CSV").'</a>';
	}

}
?>
