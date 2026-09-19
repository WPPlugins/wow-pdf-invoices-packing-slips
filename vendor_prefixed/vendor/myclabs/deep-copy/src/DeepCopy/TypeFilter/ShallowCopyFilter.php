<?php

namespace WINV_Vendor\DeepCopy\TypeFilter;

/**
 * @final
 * @internal
 */
class ShallowCopyFilter implements TypeFilter
{
    /**
     * {@inheritdoc}
     */
    public function apply($element)
    {
        return clone $element;
    }
}
