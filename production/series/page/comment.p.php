<?php
new \series\CommentPage(fn($data) => \structure\StructureLib::load($data))
	->getElement(fn($data) => \series\CommentLib::getById(INPUT('id', 'int'))->validateProperty('structure', $data->eStructure))
	->update(fn($data) => throw new ViewAction($data))
	->doUpdate(fn() => throw new BackAction())
	->doDelete(fn($data) => throw new ViewAction($data));

(new Page(function($data) {

		\structure\StructureLib::load($data);

		$data->cTask = \series\TaskLib::getByIds(REQUEST('ids', 'array'))->validateProperty('structure', $data->eStructure)->validate();

		new \series\Comment(['structure' => $data->eStructure])->validate('canWrite');

		\series\Task::validateBatch($data->cTask);

	}))
	->get('createCollection', fn($data) => throw new ViewAction($data))
	->post('doCreateCollection', function($data) {

		$fw = new FailWatch();

		$e = new \series\Comment();
		$e->build(['text'], $_POST);

		$fw->validate();

		\series\CommentLib::createForTasks($data->cTask, $e);

		throw new BackAction();

	});
?>
