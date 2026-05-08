from flask import Flask, request, jsonify
import joblib

app = Flask(__name__)

# LOAD YOUR TRAINED MODEL
model = joblib.load("student_pass_model.pkl")

@app.route('/predict', methods=['POST'])
def predict():
    data = request.json

    hours = float(data['study_hours'])
    score = float(data['previous_score'])

    prediction = model.predict([[hours, score]])

    result = "Pass" if prediction[0] == 1 else "Fail"

    return jsonify({"prediction": result})

if __name__ == '__main__':
    app.run(port=5000, debug=True)