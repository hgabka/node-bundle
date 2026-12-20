<?php

namespace Hgabka\NodeBundle\LinkCheck;

/**
 * What is wrong with a link; the values are translation keys too.
 */
enum LinkProblem: string
{
    case Missing = 'missing';
    case Deleted = 'deleted';
    case Offline = 'offline';
    case HttpError = 'http_error';
    case Unreachable = 'unreachable';
}
