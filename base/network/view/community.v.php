<?php
new AdaptativeView('/groupe/{id}/membres/fermes', function($data, CommunityCommonTemplate $t) {

	$t->title = s("Fermes");
	$t->tab = 'members';

	$class = \structure\StructureUi::getClass($data->eStructure);

	$t->mainTitle = \main\DesignUi::getPageHeader(s("Les membres"), create: $data->eStructure->getMember()->isStaff() ? \network\ProducerUi::getCreate($data->eStructure) : '');
	$t->mainTabs = new $class()->getMembersTabs($data->eStructure, 'farms');

	echo new \network\ProducerUi()->getList($data->eStructure, $data->cProducer, $data->producers, $data->status);

});

new AdaptativeView('/groupe/{id}/personne/{person}', function($data, CommunityCommonTemplate $t) {

	$t->title = \network\PersonUi::getName($data->ePerson);
	$t->tab = 'members';

	$t->mainTitle = new \network\PersonUi()->getTitle($data->ePerson, level: $t->getTitleLevel());

	echo new \network\PersonUi()->getOne($data->ePerson);

});

new AdaptativeView('/groupe/{id}/ferme/{producer}', function($data, CommunityCommonTemplate $t) {

	$t->title = $data->eProducer['name'];
	$t->tab = 'members';

	$t->mainTitle = new \network\ProducerUi()->getTitle($data->eProducer, level: $t->getTitleLevel());

	echo new \network\ProducerUi()->getOne($data->eProducer);

});
?>
