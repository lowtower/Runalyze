package main

import (
	"fmt"
	"io"
	"math"
	"reflect"
	"regexp"
	"strconv"
	"strings"
	"time"

	"github.com/muktihari/fit/kit/datetime"
	"github.com/muktihari/fit/profile"
	"github.com/muktihari/fit/profile/basetype"
	"github.com/muktihari/fit/profile/factory"
	"github.com/muktihari/fit/profile/typedef"
	"github.com/muktihari/fit/profile/untyped/fieldnum"
	"github.com/muktihari/fit/profile/untyped/mesgnum"
	"github.com/muktihari/fit/proto"
)

const degreesPerSemicircle = 180.0 / (1 << 31)

var (
	whitespace   = regexp.MustCompile(`\s+`)
	nonWordBytes = regexp.MustCompile(`[^A-Za-z0-9_]`)
)

type developerFieldKey struct{ dataIndex, number byte }

type developerField struct {
	name     string
	baseType basetype.BaseType
}

// newMessageWriter returns a listener that remembers the descriptions of developer fields.
func newMessageWriter(output io.Writer) listener {
	developerFields := map[developerFieldKey]developerField{}

	return func(mesg proto.Message) {
		if mesg.Num == mesgnum.FieldDescription {
			rememberDeveloperField(developerFields, &mesg)
		}

		fmt.Fprintf(output, "= TYPE=%d ", proto.LocalMesgNum(mesg.Header))
		if name := messageName(mesg.Num); name != "" {
			fmt.Fprintf(output, "NAME=%s ", name)
		}
		fmt.Fprintf(output, "NUMBER=%d\n", mesg.Num)

		for i := range mesg.Fields {
			writeField(output, &mesg, &mesg.Fields[i])
		}

		for _, field := range mesg.DeveloperFields {
			key := developerFieldKey{field.DeveloperDataIndex, field.Num}
			if description := developerFields[key]; field.Value.Valid(description.baseType) {
				name := fmt.Sprintf("%d_%d_%s", key.dataIndex, key.number, description.name)
				writeValue(output, name, field.Value, formatNumber)
			}
		}

		fmt.Fprintln(output, "==")
	}
}

func rememberDeveloperField(fields map[developerFieldKey]developerField, mesg *proto.Message) {
	key := developerFieldKey{
		mesg.FieldValueByNum(fieldnum.FieldDescriptionDeveloperDataIndex).Uint8(),
		mesg.FieldValueByNum(fieldnum.FieldDescriptionFieldDefinitionNumber).Uint8(),
	}
	name := whitespace.ReplaceAllString(text(mesg.FieldValueByNum(fieldnum.FieldDescriptionFieldName)), "_")

	fields[key] = developerField{
		name: nonWordBytes.ReplaceAllStringFunc(name, func(char string) string {
			return fmt.Sprintf("_%02x_", char[0])
		}),
		baseType: basetype.BaseType(mesg.FieldValueByNum(fieldnum.FieldDescriptionFitBaseTypeId).Uint8()),
	}
}

func writeField(output io.Writer, mesg *proto.Message, field *proto.Field) {
	if !field.Value.Valid(field.BaseType) {
		return
	}

	name, fieldType, scale, offset, units := field.Name, field.Type, field.Scale, field.Offset, field.Units
	if subField := field.SubFieldSubstitution(mesg); subField != nil && !isCyclingStrokes(mesg, subField) {
		name, fieldType, scale, offset, units = subField.Name, subField.Type, subField.Scale, subField.Offset, subField.Units
	}

	if parserName, ok := parserNames[mesg.Num][field.Num]; ok {
		name = parserName
	} else if name == factory.NameUnknown {
		name = fmt.Sprintf("unknown%d", field.Num)
	}

	if fieldsWithoutUnits[mesg.Num][field.Num] {
		units = ""
	}

	writeValue(output, name, field.Value, func(raw any) string {
		if reflect.DeepEqual(raw, field.BaseType.Invalid()) {
			return formatNumber(raw)
		}

		return interpret(raw, fieldType, field.BaseType, scale, offset, units)
	})
}

// isCyclingStrokes reports whether Garmin's profile calls the crank revolutions of a ride strokes.
// The parser reads strokes only for swimming.
func isCyclingStrokes(mesg *proto.Message, subField *proto.SubField) bool {
	if subField.Name != "total_strokes" {
		return false
	}

	sport := mesg.FieldValueByNum(fieldnum.SessionSport)
	if mesg.Num == mesgnum.Lap {
		sport = mesg.FieldValueByNum(fieldnum.LapSport)
	}

	return typedef.Sport(sport.Uint8()) != typedef.SportSwimming
}

func writeValue(output io.Writer, name string, value proto.Value, interpreted func(raw any) string) {
	switch value.Type() {
	case proto.TypeInvalid:
		return
	case proto.TypeString, proto.TypeSliceString:
		fmt.Fprintf(output, "--- %s=\"%s\"\n", name, text(value))
		return
	}

	raw := elements(value)
	if len(raw) == 0 {
		return
	}

	interpretedValues := make([]string, len(raw))
	for i := range raw {
		interpretedValues[i] = interpreted(raw[i])
	}

	fmt.Fprintf(output, "--- %s=%s=%s\n", name, formatNumber(raw[0]), strings.Join(interpretedValues, ","))
}

func elements(value proto.Value) []any {
	list := reflect.ValueOf(value.Any())
	if list.Kind() != reflect.Slice {
		return []any{value.Any()}
	}

	result := make([]any, list.Len())
	for i := range result {
		result[i] = list.Index(i).Interface()
	}

	return result
}

// text returns a string without line breaks, because each field has one line in the output.
func text(value proto.Value) string {
	result := value.String()
	if value.Type() == proto.TypeSliceString {
		result = strings.Join(value.SliceString(), "")
	}

	return strings.NewReplacer("\r", " ", "\n", " ").Replace(result)
}

func interpret(raw any, fieldType profile.ProfileType, baseType basetype.BaseType, scale, offset float64, units string) string {
	number := toFloat(raw)

	switch fieldType {
	case profile.DateTime:
		return datetime.ToTime(uint32(number)).UTC().Format(time.RFC3339)
	case profile.File:
		return nameOr(typedef.File(number).String(), raw)
	case profile.MesgNum:
		return nameOr(typedef.MesgNum(number).String(), raw)
	case profile.Manufacturer:
		return nameOr(typedef.Manufacturer(number).String(), raw)
	case profile.GarminProduct:
		return nameOr(typedef.GarminProduct(number).String(), raw)
	case profile.Event:
		return nameOr(typedef.Event(number).String(), raw)
	case profile.EventType:
		return nameOr(typedef.EventType(number).String(), raw)
	case profile.Sport:
		return nameOr(typedef.Sport(number).String(), raw)
	case profile.SourceType:
		return nameOr(typedef.SourceType(number).String(), raw)
	case profile.FitBaseType:
		return nameOr(basetype.BaseType(number).String(), raw)
	}

	result := formatNumber(raw)
	if units == "semicircles" {
		result, units = strconv.FormatFloat(number*degreesPerSemicircle, 'f', 7, 64), "deg"
	} else if scale != 1 || offset != 0 {
		decimals := int(math.Log10(scale + 9))
		result = strconv.FormatFloat(number/scale-offset, 'f', decimals, 64)
	}

	if units != "" {
		result += " " + units
	}

	return result
}

func nameOr(name string, raw any) string {
	if name = typeName(name); name != "" {
		return name
	}

	return formatNumber(raw)
}

// typeName returns an empty string for a value without a name, which the library prints as "EventInvalid(37)".
func typeName(name string) string {
	if strings.Contains(name, "(") {
		return ""
	}

	return name
}

func toFloat(raw any) float64 {
	value := reflect.ValueOf(raw)
	switch {
	case value.CanInt():
		return float64(value.Int())
	case value.CanUint():
		return float64(value.Uint())
	case value.CanFloat():
		return value.Float()
	}

	return 0
}

func formatNumber(raw any) string {
	value := reflect.ValueOf(raw)
	if value.CanFloat() {
		return strconv.FormatFloat(value.Float(), 'g', 15, 64)
	}

	return fmt.Sprint(raw)
}
