<?php
/**
 * Les gestes des annotations d'une opération bancaire, dans la ligne de la liste. Chaque action ne
 * renvoie que ce qui change (`annotation.v.php`) : le bloc de la ligne et son repère, que
 * `bankAnnotationPrepareRow()` recalcule depuis la base plutôt que de les déduire du geste.
 *
 * La suppression est journalisée ici et non dans `AnnotationLib` : elle y sert aussi à celle d'un
 * compte ou d'un import, qui n'ont pas d'annotation à raconter une à une.
 */
new Page(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->get('row', function($data) {

		$data->eCashflow = \bank\CashflowLib::getById(GET('cashflow', '?int'))->validate('canRead');
		bankAnnotationPrepareRow($data, GET('open', 'bool'));

		throw new ViewAction($data);

	});

new \bank\AnnotationPage(function($data) {

	\structure\StructureLib::load($data, accounting: TRUE);

	$data->eStructure->validate('canObserveAccounting');

})
	->getCreateElement(function($data) {

		$eCashflow = \bank\CashflowLib::getById(INPUT('cashflow', '?int'));

		if($eCashflow->empty()) {
			throw new NotExistsAction();
		}

		return new \bank\Annotation([
			'cashflow' => $eCashflow,
		]);

	})
	->create(function($data) {

		$data->e['createdBy'] = \user\ConnectionLib::getOnline();
		$data->e['open'] = GET('open', 'bool');
		\bank\AnnotationLib::attachRole(new Collection([$data->e]));

		$data->eCashflow = $data->e['cashflow'];
		bankAnnotationPrepareRow($data, TRUE);

		throw new ViewAction($data);

	})
	->doCreate(function($data) {

		$data->eCashflow = $data->e['cashflow'];
		bankAnnotationPrepareRow($data, POST('open', 'bool'));

		throw new ViewAction($data);

	})
	->update(function($data) {

		$data->eCashflow = \bank\CashflowLib::getById($data->e['cashflow']['id']);
		bankAnnotationPrepareRow($data, GET('open', 'bool'));

		throw new ViewAction($data);

	})
	->doUpdate(function($data) {

		$data->eCashflow = \bank\CashflowLib::getById($data->e['cashflow']['id']);
		bankAnnotationPrepareRow($data, POST('open', 'bool'));

		throw new ViewAction($data);

	})
	->doDelete(function($data) {

		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASHFLOW_ANNOTATION_DELETE, $data->e);

		$data->eCashflow = \bank\CashflowLib::getById($data->e['cashflow']['id']);
		bankAnnotationPrepareRow($data, POST('open', 'bool'));

		throw new ViewAction($data);

	});

/**
 * La ligne après un geste, dans l'état où il l'a trouvée : ouverte, elle reste affichée quand la roue
 * masque les annotations. Vidée de ses annotations, elle n'a plus rien à montrer et se referme, comme
 * au rechargement.
 *
 * `readonly` ne retire que les gestes affichés : chaque action reste validée par `AnnotationPage`.
 */
function bankAnnotationPrepareRow(\stdClass $data, bool $open): void {

	\bank\AnnotationLib::attach(new Collection([$data->eCashflow]));

	$data->open = ($open and $data->eCashflow['nAnnotation'] > 0);

	$data->editable = (
		$data->eStructure->canManageAccounting() and
		INPUT('readonly', 'bool') === FALSE
	);

}
?>
