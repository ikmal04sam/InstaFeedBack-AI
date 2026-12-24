import kagglehub

# Download latest version
path = kagglehub.competition_download('learning-agency-lab-automated-essay-scoring-2')

print("Path to competition files:", path)