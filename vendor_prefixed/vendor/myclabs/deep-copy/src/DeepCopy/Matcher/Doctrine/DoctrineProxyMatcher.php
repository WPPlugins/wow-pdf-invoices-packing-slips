<?php

namespace WINV_Vendor\DeepCopy\Matcher\Doctrine;

use WINV_Vendor\DeepCopy\Matcher\Matcher;
use WINV_Vendor\Doctrine\Persistence\Proxy;
/**
 * @final
 * @internal
 */
class DoctrineProxyMatcher implements Matcher
{
    /**
     * Matches a Doctrine Proxy class.
     *
     * {@inheritdoc}
     */
    public function matches($object, $property)
    {
        return $object instanceof Proxy;
    }
}
