
import numpy as np
import tensorflow as tf
import tf_keras

from PIL import Image
from io import BytesIO


class ImageMatcher:

    def __init__(self):
        print("Loading MobileNetV2...")

        self.model = tf_keras.applications.MobileNetV2(
            weights="imagenet",
            include_top=False,
            pooling="avg"
        )

        print("MobileNetV2 loaded successfully!")

    def extract_features(self, image_bytes):
        image = Image.open(BytesIO(image_bytes)).convert("RGB")
        image = image.resize((224, 224))

        image_array = np.array(image, dtype=np.float32)
        image_array = np.expand_dims(image_array, axis=0)

        image_array = tf_keras.applications.mobilenet_v2.preprocess_input(
            image_array
        )

        features = self.model.predict(image_array, verbose=0)
        features = features[0]

        features = features / (np.linalg.norm(features) + 1e-10)

        return features.tolist()

    @staticmethod
    def compare_features(features1, features2):
        vector1 = np.array(features1)
        vector2 = np.array(features2)

        similarity = np.dot(vector1, vector2)

        return round(float(similarity) * 100, 2)
