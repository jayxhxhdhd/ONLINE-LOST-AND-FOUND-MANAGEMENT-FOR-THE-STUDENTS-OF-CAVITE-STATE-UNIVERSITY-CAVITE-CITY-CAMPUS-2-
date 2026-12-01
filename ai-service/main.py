from contextlib import asynccontextmanager

from fastapi import FastAPI, UploadFile, File, HTTPException
from image_model import ImageMatcher


matcher = None


@asynccontextmanager
async def lifespan(app: FastAPI):
    global matcher

    print("Starting AI image matching service...")
    matcher = ImageMatcher()

    yield

    print("Shutting down AI image matching service...")


app = FastAPI(
    title="Campus Lost and Found AI Service",
    description="MobileNetV2 image feature extraction and similarity matching.",
    version="1.0.0",
    lifespan=lifespan
)


@app.get("/")
def home():
    return {
        "message": "Campus Lost and Found AI Service is running."
    }


@app.get("/health")
def health():
    return {
        "status": "healthy",
        "model_loaded": matcher is not None
    }


@app.post("/extract-features")
async def extract_features(file: UploadFile = File(...)):
    if matcher is None:
        raise HTTPException(status_code=503, detail="Model is not loaded.")

    try:
        image_bytes = await file.read()

        if not image_bytes:
            raise HTTPException(status_code=400, detail="Uploaded file is empty.")

        features = matcher.extract_features(image_bytes)

        return {
            "filename": file.filename,
            "feature_count": len(features),
            "features": features
        }

    except HTTPException:
        raise
    except Exception:
        raise HTTPException(
            status_code=400,
            detail="Unable to process the uploaded image."
        )


@app.post("/compare")
async def compare_images(
    image1: UploadFile = File(...),
    image2: UploadFile = File(...)
):
    if matcher is None:
        raise HTTPException(status_code=503, detail="Model is not loaded.")

    try:
        image1_bytes = await image1.read()
        image2_bytes = await image2.read()

        if not image1_bytes or not image2_bytes:
            raise HTTPException(status_code=400, detail="Both images are required.")

        features1 = matcher.extract_features(image1_bytes)
        features2 = matcher.extract_features(image2_bytes)

        similarity = matcher.compare_features(features1, features2)

        return {
            "similarity": similarity,
            "message": "Image comparison completed."
        }

    except HTTPException:
        raise
    except Exception:
        raise HTTPException(
            status_code=400,
            detail="Unable to compare the uploaded images."
        )
