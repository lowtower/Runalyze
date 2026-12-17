# Devices

Notes on device support, focused on the Garmin FIT import that this fork was
built around. Other GPS devices (GPX files, ApeMap, OruxMaps) work through
the regular importers.

## Garmin watches

Tested devices: Forerunner 45S, Fenix 6 (this list grew over time; older
entries also cover Forerunner 640/645/935/945/735 and Fenix 3/5).

## Imported FIT attributes

The fork imports a wide range of FIT attributes beyond the base release:

- Training effects: total aerobic, total anaerobic, training effect benefit
  (1=Recovery … 7=Sprint)
- Respiration rate (average, maximum) and continuous respiration rate
- Performance condition (continuous value in `runalyze_trackdata`,
  start/end value in the activity purpose column)
- Temperature: session average, battery recordings average, or average of
  stored track/continuous-data temperatures (in this priority)
- Lactate threshold heart rate and lactate threshold pace
- Total ascent/descent (device-original values)
- Recovery time, VO2max, performance conditions, HRV
- Sweat loss (ml), calories in rest
- Training load peak
- Heart-rate zones: `max_hr_user`, `hr_zone_bounds`,
  `fit_seconds_hr_zones` (stored, not yet displayed)
- Self-evaluation: feeling and perceived effort (Fenix firmware 19.20+,
  self-evaluation must be enabled on the watch)
- Swim data: strokes, SWOLF, rest laps, lanes
- Strength training: sets, weight, repetitions, exercise names
- Run/Walk recognition and PacePro plans ("Pace Goal")
- Custom workout targets: pace, heart rate, cadence, power

Missing heart rates or altitudes in FIT/GPX files no longer fail the import:
`NULL` values are filled instead.

## Self-evaluation based auto detection

Auto detection of training types works in **batch/bulk import only** and
requires training types with these shortcuts configured for your sport:

| Shortcut | Type | Trigger (perceived effort / feel) |
| --- | --- | --- |
| `IT` | Interval training | at least 3 interval laps with 2 recovery laps |
| `RG` | Regeneration run | effort = 1 (very light), feel = 5 (very strong) |
| `TR` | Tempo run | effort = 10 (maximum), feel = 1 (very weak) |
| `GA` | Basic endurance | effort = 1, feel = 4 (strong) |
| `PG` | Pace Goal | Garmin PacePro plan present |

FIT workout names are auto-mapped to training types with the same name; auto
detection and Pace Goal have priority over name mapping.

## Swimming

- Rest laps (LAP button during breaks) are marked as "rest", excluded from
  laps widgets and SWOLF calculation; activity time is the real swimming
  time.
- The laps table shows strokes/lane, SWOLF, SWOLF cycles, total lanes and
  total strokes per active lane.
- A separate table shows 100-meter intervals with pace, SWOLF, strokes and
  the difference to the previous interval.
- With a HRM-Run sensor, continuous respiration rate diagrams are available.

## Strength training

Sets (active and rest) are stored as laps with duration; weight, repetitions
and exercise names are stored in `training.splits_additional` and shown
dynamically in the laps window. Cycles, types and weights on set level are
not imported yet.

## Bouldering / climbing

Bouldering and indoor climbing are recognised on import. Route
count/difficulty, rest times and some other values are not imported yet.
