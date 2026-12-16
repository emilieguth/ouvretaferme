<?php
/**
 * Le bilan de l'année d'une AMAP, que le bureau ouvre depuis la roue des Distributions. La période et son
 * contrôle sont ceux de l'export du bilan (`csv:exportPeriod`) : l'année du bilan (`BalanceLib::getPeriodDefault()`),
 * ou les deux bornes que le bureau choisit. La garde est celle de l'export, `canPersonalData`, qui réserve la
 * page au bureau, et `isAmap` la ferme aux structures productrices.
 */
/**
 * Les bornes de l'adresse, ou la période par défaut quand elle n'en porte aucune. Le panneau les contrôle avant d'y
 * mener : une adresse qui en porte de fausses est forgée.
 */
$period = function($data): void {

	if(get_exists('startAt') or get_exists('endAt')) {
		$data->startAt = GET('startAt');
		$data->endAt = GET('endAt');
	} else {
		[$data->startAt, $data->endAt] = \amap\BalanceLib::getPeriodDefault();
	}

	$fw = new FailWatch();

	\amap\BalanceLib::checkPeriod($data->startAt, $data->endAt);

	$fw->validate(onKo: fn() => throw new NotExpectedAction('Invalid period.'));

	$data->eStructure = $data->e;

};

new \structure\StructurePage()
	->applyElement(fn($data, \structure\Structure $e) => \structure\StructureLib::connectDatabase($e, migrate: $e->canRead()))
	->read('/ferme/{id}/bilan', function($data) use($period) {

		$period($data);

		$data->review = \amap\ReviewLib::get($data->e, $data->startAt, $data->endAt);

		throw new AmapAction($data);

	}, validate: ['canPersonalData', 'isAmap'])
	/**
	 * Le document, fabriqué comme la feuille de distribution (`page/sheet.p.php`) : Puppeteer lit la route distante,
	 * qui rend le HTML par la même lecture que l'écran.
	 */
	->read('pdf', function($data) use($period) {

		$period($data);

		$url = '/amap/review:getPdf?'.http_build_query(['id' => $data->e['id'], 'startAt' => $data->startAt, 'endAt' => $data->endAt]);
		$filename = \amap\ReviewUi::getPdfFilename($data->startAt, $data->endAt);

		$content = \selling\PdfLib::build($url, $filename);

		if($content === NULL) {
			throw new NotExistsAction();
		}

		throw new PdfAction($content, $filename);

	}, validate: ['canPersonalData', 'isAmap'])
	// Clé distante `selling`, celle que `PdfLib::build()` signe. Aucun droit ne se lit ici, faute de connecté :
	// l'action `pdf` les a lus avant de faire signer l'adresse, bornes comprises.
	->remote('getPdf', 'selling', function($data) use($period) {

		$period($data);

		$data->review = \amap\ReviewLib::get($data->e, $data->startAt, $data->endAt);

		throw new ViewAction($data);

	})
	->read('period', function($data) {

		$data->startAt = GET('startAt', fn($value) => \Filter::check('date', $value));
		$data->endAt = GET('endAt', fn($value) => \Filter::check('date', $value));

		if($data->startAt === NULL or $data->endAt === NULL) {
			[$data->startAt, $data->endAt] = \amap\BalanceLib::getPeriodDefault();
		}

		throw new ViewAction($data);

	}, validate: ['canPersonalData', 'isAmap'])
	// Une lecture et non une écriture : le panneau envoie ses bornes en GET (`ReviewUi::getPeriod()`), et l'action ne
	// fait que les contrôler avant d'y mener.
	->read('doPeriod', function($data) {

		$data->startAt = GET('startAt');
		$data->endAt = GET('endAt');

		$fw = new FailWatch();

		\amap\BalanceLib::checkPeriod($data->startAt, $data->endAt);

		$fw->validate();

		throw new ViewAction($data);

	}, validate: ['canPersonalData', 'isAmap']);
?>
