<?php

/*
 * For Apache/XAMPP setups that serve the project root: send visitors to public/.
 * (With "php -S localhost:8000 -t public" or a vhost pointing at public/, this file is not used.)
 */
header('Location: public/', true, 302);
