# Runs the Python forecast service (FastAPI) in a Docker container.
#
# From the project root (PowerShell):
#   Build:       docker build -t predictive-inventory-ml ml
#   Run:         docker run --rm -p 127.0.0.1:8001:8001 `
#                  -v "${PWD}\backend\database:/data" `
#                  -v "${PWD}\ml\models:/app/models" `
#                  predictive-inventory-ml
#
# The -v lines mount Laravel's database and the trained model into the container.

FROM python:3.12-slim

WORKDIR /app

# Copy only the package list first: packages are not reinstalled when the code changes (faster)
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

# Then copy the code
COPY src ./src

# Laravel's database will be at this path in the container (mounted with -v above)
ENV DB_PATH=/data/database.sqlite

EXPOSE 8001

# 0.0.0.0 is needed inside the container; it is only exposed on 127.0.0.1 (the run command above)
CMD ["uvicorn", "src.api:app", "--host", "0.0.0.0", "--port", "8001"]
