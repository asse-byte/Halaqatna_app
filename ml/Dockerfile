# Bookworm, not the default trixie: trixie's OpenSSL 3.5 opens TLS with a large post-quantum
# key share, and from the pilot VM's network pip then stalls against pypi.org until it times
# out. Bookworm's OpenSSL 3.0 builds normally there.
FROM python:3.12-slim-bookworm
WORKDIR /srv
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY . .
EXPOSE 8000
CMD ["uvicorn", "main:app", "--host", "0.0.0.0", "--port", "8000"]
