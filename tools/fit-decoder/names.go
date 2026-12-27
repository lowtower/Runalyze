package main

import (
	"github.com/muktihari/fit/profile/typedef"
	"github.com/muktihari/fit/profile/untyped/mesgnum"
)

// Undocumented messages. Garmin's profile does not list them.
const (
	mesgNumBattery     typedef.MesgNum = 104
	mesgNumUserMetrics typedef.MesgNum = 140
)

// Names that the parser expects and that Garmin's profile does not have or spells differently.
var parserNames = map[typedef.MesgNum]map[byte]string{
	mesgnum.UserProfile: {
		39: "xxx39", // VO2max in MET
	},
	mesgnum.DeviceInfo: {
		1: "device_type",
	},
	mesgnum.Session: {
		78:  "total_active_time",
		168: "xxx168", // training load peak
		169: "avg_respiration_rate",
		170: "max_respiration_rate",
		178: "sweat_loss",
		188: "training_effect_benefit",
		192: "self_evaluation_felt",
		193: "self_evaluation_perceived_effort",
		196: "total_calories_rest",
	},
	mesgnum.Record: {
		90:  "perf_cond",
		108: "respiration_rate",
	},
	mesgnum.Set: {
		5: "type",
		6: "start_timestamp",
	},
	mesgnum.TimeInZone: {
		11: "max_hr",
		12: "resting_hr",
		13: "threshold_hr",
	},
	mesgnum.Split: {
		75: "pacep_plan_duration",
		76: "pacep_plan_distance",
	},
	mesgNumBattery: {
		3: "temperature",
	},
	mesgNumUserMetrics: {
		9:  "recovery_time",
		14: "lactate_threshold_hr_bpm",
		16: "lactate_threshold_pace",
		17: "performance_condition_end",
	},
}

// Fields whose interpreted values the parser reads as plain numbers.
var fieldsWithoutUnits = map[typedef.MesgNum]map[byte]bool{
	mesgnum.Record:     {8: true}, // compressed_speed_distance
	mesgnum.TimeInZone: {6: true}, // hr_zone_high_boundary
}

func messageName(num typedef.MesgNum) string {
	if num == mesgNumBattery {
		return "battery"
	}

	return typeName(num.String())
}
