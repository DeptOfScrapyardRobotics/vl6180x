<?php

namespace DeptOfScrapyardRobotics\Sensors\VL6180X\Enums;

/** Bits 7:4 of RESULT__ALS_STATUS. */
enum VL6180XLightError: int
{
    case NONE = 0;
    case OVERFLOW = 1;
    case UNDERFLOW = 2;
}
