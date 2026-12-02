
import csv
import json
from pathlib import Path

from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import accuracy_score, classification_report
from sklearn.model_selection import train_test_split
from sklearn.pipeline import Pipeline
from sklearn.impute import SimpleImputer

BASE_DIR = Path(__file__).resolve().parent
DATASET_PATH = BASE_DIR / "training_data.csv"
MODEL_PATH = BASE_DIR / "random_forest_model.joblib"
REPORT_PATH = BASE_DIR / "training_report.json"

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
    with DATASET_PATH.open("r", newline="", encoding="utf-8") as file:
        reader = csv.DictReader(file)

        required_columns = set(FEATURES + ["is_match"])
        actual_columns = set(reader.fieldnames or [])

        missing_columns = required_columns - actual_columns

        if missing_columns:
            raise ValueError(
                f"Missing CSV columns: {', '.join(sorted(missing_columns))}"
            )

        rows = list(reader)

    if len(rows) < 10:
        raise ValueError(
            "Not enough verified training examples. "
            "Collect at least 10 labeled pairs first."
        )

    X = []
    y = []

    for row in rows:
        X.append([
    float(row[name]) if row[name].strip() else float("nan")
    for name in FEATURES
])
        label = int(row["is_match"])

        if label not in (0, 1):
            raise ValueError("is_match must be 0 or 1.")

        y.append(label)

    if len(set(y)) != 2:
        raise ValueError(
            "Training data must contain both matching (1) "
            "and non-matching (0) examples."
        )

    class_counts = {label: y.count(label) for label in (0, 1)}

    if min(class_counts.values()) < 2:
        raise ValueError(
            "At least two examples of each class are needed "
            "for this initial training process."
        )

    X_train, X_test, y_train, y_test = train_test_split(
        X,
        y,
        test_size=0.25,
        random_state=42,
        stratify=y,
    )

    model = Pipeline([
        ("imputer", SimpleImputer(strategy="median")),
        ("classifier", RandomForestClassifier(
            n_estimators=200,
            max_depth=8,
            min_samples_leaf=2,
            class_weight="balanced",
            random_state=42,
        )),
    ])

    model.fit(X_train, y_train)

    predictions = model.predict(X_test)
    accuracy = accuracy_score(y_test, predictions)

    report = {
        "examples": len(rows),
        "training_examples": len(X_train),
        "testing_examples": len(X_test),
        "class_counts": {
            "match": class_counts[1],
            "non_match": class_counts[0],
        },
        "accuracy": accuracy,
        "classification_report": classification_report(
            y_test,
            predictions,
            labels=[0, 1],
            target_names=["non_match", "match"],
            zero_division=0,
            output_dict=True,
        ),
        "features": FEATURES,
    }

    import joblib
    joblib.dump(model, MODEL_PATH)

    REPORT_PATH.write_text(
        json.dumps(report, indent=4),
        encoding="utf-8",
    )

    print("Random Forest training completed.")
    print(f"Model saved to: {MODEL_PATH}")
    print(f"Report saved to: {REPORT_PATH}")
    print(f"Test accuracy: {accuracy:.2%}")


if __name__ == "__main__":
    main()
