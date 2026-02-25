<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

$view['slots']->append('modal', $view->render('MauticCoreBundle:Helper:modal.html.php', [
    'id'     => 'customItemLookupModal',
    'size'   => 'xl',
]));
