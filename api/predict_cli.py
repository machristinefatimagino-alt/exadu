#!/usr/bin/env python3
import sys
import json
import os

try:
    import joblib
except Exception as e:
    print(json.dumps({'error': 'Missing dependency joblib: ' + str(e)}))
    sys.exit(1)


def main():
    if len(sys.argv) < 3:
        print(json.dumps({'error': 'Usage: predict_cli.py <study_hours> <previous_score>'}))
        sys.exit(1)

    try:
        hours = float(sys.argv[1])
        score = float(sys.argv[2])
    except Exception as e:
        print(json.dumps({'error': 'Invalid numeric inputs: ' + str(e)}))
        sys.exit(1)

    base = os.path.dirname(__file__)
    model_path = os.path.join(base, 'student_pass_model.pkl')

    if not os.path.exists(model_path):
        print(json.dumps({'error': f'Model file not found at {model_path}'}))
        sys.exit(1)

    try:
        model = joblib.load(model_path)
    except Exception as e:
        print(json.dumps({'error': 'Failed to load model: ' + str(e)}))
        sys.exit(1)

    try:
        prediction = model.predict([[hours, score]])
    except Exception as e:
        print(json.dumps({'error': 'Model prediction failed: ' + str(e)}))
        sys.exit(1)

    result = 'Pass' if int(prediction[0]) == 1 else 'Fail'
    print(json.dumps({'prediction': result}))


if __name__ == '__main__':
    main()
