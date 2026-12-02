import json
import sys
from pathlib import Path

import joblib
import math

BASE_DIR = Path(__file__).resolve().parent
MODEL_PATH = BASE_DIR / "random_forest_model.joblib"

FEATURES = [
    "title_similarity",
    "description_similarity",
    "location_similarity",
    "category_match",
    "date_difference_days",
    "image_similarity",
    "brand_match",
    "color_match",
    "size_match",
]


def main():
    if not MODEL_PATH.exists():
        raise FileNotFoundError(f"Model not found: {MODEL_PATH}")

    model = joblib.load(MODEL_PATH)

    input_data = json.load(sys.stdin)

    if not isinstance(input_data, list):
        raise ValueError("Input must be a JSON list.")

    feature_rows = []

    for pair in input_data:
        feature_row = []

        for name in FEATURES:
            value = pair.get(name)

            if value is None or value == "":
                feature_row.append(float("nan"))
            else:
                number = float(value)

                if not math.isfinite(number):
                    raise ValueError(f"Invalid value for feature: {name}")

                feature_row.append(number)

        feature_rows.append(feature_row)

    if not feature_rows:
        print(json.dumps({"predictions": []}))
        return

    predictions = model.predict(feature_rows)
    probabilities = model.predict_proba(feature_rows)

    match_class_index = list(model.classes_).index(1)

    results = []

    for prediction, probability_row in zip(predictions, probabilities):
        results.append({
            "is_match": int(prediction),
            "match_probability": float(probability_row[match_class_index]),
        })

    print(json.dumps({"predictions": results}))


if __name__ == "__main__":
    try:
        main()
    except Exception as error:
        print(json.dumps({"error": str(error)}))
        sys.exit(1)
