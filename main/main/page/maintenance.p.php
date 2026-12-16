<?php
new Page()
	->http('index', fn($data) => throw new ViewAction($data));

?>
